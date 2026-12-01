<?php

namespace App\Modules\Attendance\Services;

use App\Models\Attendance;
use App\Models\Leave;
use App\Models\MonthlySchedule;
use App\Models\NationalHoliday;
use App\Models\NotificationLog;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FcmService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScheduleService
{
    /**
     * Generate a non-destructive preview of monthly schedules (§5.2):
     * - Marks Saturday/Sunday and national holidays as 'L' (Libur)
     * - Preserves existing 'is_piket' schedules (`PK`, `PA`)
     * - Assigns default work shift (`P`) to regular workdays
     * - Counts how many existing schedules would be overwritten
     *
     * @return array{
     *   year: int,
     *   month: int,
     *   days_in_month: int,
     *   users_count: int,
     *   total_slots: int,
     *   preserved_piket_count: int,
     *   overwrite_count: int,
     *   holidays_count: int,
     *   entries: array<int, array<string, mixed>>
     * }
     */
    public function previewMonthlyGeneration(
        int $year,
        int $month,
        ?string $division = null,
        ?int $officeLocationId = null,
        string $defaultShiftCode = 'P',
        ?int $userId = null
    ): array {
        $startDate = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->startOfMonth();
        $daysInMonth = $startDate->daysInMonth;

        $usersQuery = User::query()->where('is_active', true)->excludeAtasan()->orderBy('name');
        if ($userId) {
            $usersQuery->where('id', $userId);
        } elseif ($division) {
            $usersQuery->where('division', $division);
        }
        $users = $usersQuery->get();

        $defaultShift = Shift::query()->where('code', $defaultShiftCode)->firstOrFail();
        $offShift = Shift::query()->where('code', 'L')->firstOrFail();
        $office = $officeLocationId
            ? OfficeLocation::query()->findOrFail($officeLocationId)
            : OfficeLocation::query()->where('is_active', true)->firstOrFail();

        $holidays = NationalHoliday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->pluck('name', 'date')
            ->all();

        $holidayDates = [];
        foreach ($holidays as $dt => $name) {
            $holidayDates[Carbon::parse((string) $dt)->toDateString()] = $name;
        }

        $existingSchedules = MonthlySchedule::query()
            ->with('shift')
            ->whereIn('user_id', $users->pluck('id'))
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get()
            ->keyBy(fn (MonthlySchedule $s): string => $s->user_id.'|'.$s->date->toDateString());

        $entries = [];
        $preservedPiketCount = 0;
        $overwriteCount = 0;

        foreach ($users as $user) {
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $currentDate = Carbon::createFromDate($year, $month, $day, 'Asia/Jakarta');
                $dateStr = $currentDate->toDateString();
                $lookupKey = $user->id.'|'.$dateStr;

                /** @var MonthlySchedule|null $existing */
                $existing = $existingSchedules->get($lookupKey);

                if ($existing && ($existing->is_locked || ($existing->shift && $existing->shift->is_piket))) {
                    $preservedPiketCount++;
                    $entries[] = [
                        'user_id' => $user->id,
                        'user_name' => $user->name,
                        'date' => $dateStr,
                        'shift_id' => $existing->shift_id,
                        'shift_code' => $existing->shift ? $existing->shift->code : 'PK',
                        'office_location_id' => $existing->office_location_id ?? $office->id,
                        'action' => 'preserve_piket',
                    ];

                    continue;
                }

                $isWeekendOrHoliday = $currentDate->isWeekend() || isset($holidayDates[$dateStr]);
                $targetShift = $isWeekendOrHoliday ? $offShift : $defaultShift;

                if ($existing && $existing->shift_id !== $targetShift->id) {
                    $overwriteCount++;
                }

                $entries[] = [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'date' => $dateStr,
                    'shift_id' => $targetShift->id,
                    'shift_code' => $targetShift->code,
                    'office_location_id' => $office->id,
                    'action' => $existing ? 'overwrite' : 'create',
                ];
            }
        }

        return [
            'year' => $year,
            'month' => $month,
            'days_in_month' => $daysInMonth,
            'users_count' => $users->count(),
            'total_slots' => count($entries),
            'preserved_piket_count' => $preservedPiketCount,
            'overwrite_count' => $overwriteCount,
            'holidays_count' => count($holidayDates),
            'entries' => $entries,
        ];
    }

    /**
     * Commit confirmed monthly schedule generation inside a transaction with audit logging (§5.2).
     *
     * @return array<string, int>
     */
    public function commitMonthlyGeneration(
        int $year,
        int $month,
        int $actorId,
        ?string $division = null,
        ?int $officeLocationId = null,
        string $defaultShiftCode = 'P',
        ?int $userId = null
    ): array {
        $preview = $this->previewMonthlyGeneration($year, $month, $division, $officeLocationId, $defaultShiftCode, $userId);

        DB::transaction(function () use ($preview, $actorId): void {
            foreach ($preview['entries'] as $entry) {
                if ($entry['action'] === 'preserve_piket') {
                    continue;
                }

                $existingRow = MonthlySchedule::query()
                    ->where('user_id', $entry['user_id'])
                    ->whereDate('date', $entry['date'])
                    ->first();

                if ($existingRow) {
                    $existingRow->update([
                        'shift_id' => $entry['shift_id'],
                        'office_location_id' => $entry['office_location_id'],
                        'updated_by' => $actorId,
                    ]);
                } else {
                    MonthlySchedule::query()->create([
                        'user_id' => $entry['user_id'],
                        'date' => $entry['date'],
                        'shift_id' => $entry['shift_id'],
                        'office_location_id' => $entry['office_location_id'],
                        'updated_by' => $actorId,
                        'created_by' => $actorId,
                    ]);
                }
            }
        });

        AuditLogger::record(
            action: 'schedule.monthly_generated',
            newValues: [
                'year' => $year,
                'month' => $month,
                'division' => $division ?? 'ALL',
                'user_id' => $userId,
                'total_slots' => $preview['total_slots'],
                'preserved_piket_count' => $preview['preserved_piket_count'],
                'overwrite_count' => $preview['overwrite_count'],
            ],
            reason: "Auto-generate jadwal shift bulanan {$year}-{$month} (§5.2)",
            actorId: $actorId
        );

        return [
            'total_slots' => $preview['total_slots'],
            'preserved_piket_count' => $preview['preserved_piket_count'],
            'overwrite_count' => $preview['overwrite_count'],
        ];
    }

    /**
     * Get list of monthly schedules with employee count, days count, and status.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMonthlyScheduleSummaries(): array
    {
        $records = MonthlySchedule::query()
            ->select('date', 'user_id')
            ->get();

        $grouped = [];
        foreach ($records as $row) {
            $dt = $row->date;
            $y = (int) $dt->year;
            $m = (int) $dt->month;
            $key = sprintf('%04d-%02d', $y, $m);
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'year' => $y,
                    'month' => $m,
                    'users' => [],
                    'dates' => [],
                ];
            }
            $grouped[$key]['users'][$row->user_id] = true;
            $grouped[$key]['dates'][$dt->toDateString()] = true;
        }

        // Include current month and recent 3 months if not in DB
        $current = Carbon::now('Asia/Jakarta');
        for ($i = 0; $i < 4; $i++) {
            $dt = $current->copy()->subMonths($i);
            $key = $dt->format('Y-m');
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'year' => (int) $dt->year,
                    'month' => (int) $dt->month,
                    'users' => [],
                    'dates' => [],
                ];
            }
        }

        krsort($grouped);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthCodes = [
            1 => 'JAN', 2 => 'FEB', 3 => 'MAR', 4 => 'APR',
            5 => 'MEI', 6 => 'JUN', 7 => 'JUL', 8 => 'AGU',
            9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DES',
        ];

        $nowYear = $current->year;
        $nowMonth = $current->month;

        $results = [];
        foreach ($grouped as $item) {
            $y = $item['year'];
            $m = $item['month'];
            $daysInMonth = Carbon::createFromDate($y, $m, 1, 'Asia/Jakarta')->daysInMonth;
            $usersCount = count($item['users']);
            $daysCount = count($item['dates']);
            if ($daysCount === 0) {
                $daysCount = $daysInMonth;
            }

            $isOngoing = ($y > $nowYear) || ($y === $nowYear && $m >= $nowMonth);

            $results[] = [
                'year' => $y,
                'month' => $m,
                'month_name' => $monthNames[$m] ?? "Bulan {$m}",
                'month_code' => $monthCodes[$m] ?? "M{$m}",
                'users_count' => $usersCount,
                'days_count' => $daysCount,
                'days_in_month' => $daysInMonth,
                'status' => $isOngoing ? 'Berjalan' : 'Selesai',
                'is_ongoing' => $isOngoing,
                'has_schedules' => count($item['users']) > 0,
            ];
        }

        return $results;
    }

    /**
     * Delete all monthly schedules for a given year & month.
     */
    public function deleteMonthSchedules(int $year, int $month, int $actorId): int
    {
        $count = MonthlySchedule::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->delete();

        AuditLogger::record(
            action: 'schedule.month_deleted',
            newValues: ['year' => $year, 'month' => $month, 'deleted_count' => $count],
            reason: "Admin menghapus jadwal shift bulanan {$year}-{$month}",
            actorId: $actorId
        );

        return $count;
    }

    /**
     * Add national holiday and automatically update regular schedules to Libur ('L').
     */
    public function addHoliday(string $date, string $name, int $actorId): NationalHoliday
    {
        $holiday = NationalHoliday::query()->updateOrCreate(
            ['date' => Carbon::parse($date)->toDateString()],
            ['name' => $name, 'description' => 'Libur Nasional', 'is_collective_leave' => false]
        );

        $offShift = Shift::query()->where('code', 'L')->first();
        if ($offShift) {
            MonthlySchedule::query()
                ->whereDate('date', $holiday->date)
                ->where('is_locked', false)
                ->whereDoesntHave('shift', fn ($q) => $q->where('is_piket', true))
                ->update([
                    'shift_id' => $offShift->id,
                    'updated_by' => $actorId,
                ]);
        }

        AuditLogger::record(
            action: 'holiday.created',
            auditable: $holiday,
            newValues: ['date' => $holiday->date->toDateString(), 'name' => $name],
            reason: "Penambahan hari libur nasional {$name} ({$date})",
            actorId: $actorId
        );

        return $holiday;
    }

    /**
     * Delete national holiday.
     */
    public function deleteHoliday(NationalHoliday $holiday, int $actorId): void
    {
        $dateStr = $holiday->date->toDateString();
        $name = $holiday->name;
        $holiday->delete();

        AuditLogger::record(
            action: 'holiday.deleted',
            newValues: ['date' => $dateStr, 'name' => $name],
            reason: "Penghapusan hari libur nasional {$name}",
            actorId: $actorId
        );
    }

    /**
     * Import piket/shift schedules from CSV or XLSX file (supports both vertical template and monthly matrix format).
     *
     * @return array{total: int, imported: int, errors: array<string>}
     */
    public function importPiketCsv(
        string $filePath,
        int $actorId,
        ?int $fallbackYear = null,
        ?int $fallbackMonth = null,
        ?string $originalExtension = null
    ): array {
        if (! file_exists($filePath)) {
            return ['total' => 0, 'imported' => 0, 'errors' => ['File tidak ditemukan']];
        }

        try {
            $rows = $this->readSpreadsheetRows($filePath, $originalExtension);
        } catch (\RuntimeException $e) {
            return ['total' => 0, 'imported' => 0, 'errors' => [$e->getMessage()]];
        }

        if (empty($rows)) {
            return ['total' => 0, 'imported' => 0, 'errors' => ['File kosong atau tidak dapat dibaca']];
        }

        $shifts = Shift::all()->keyBy(fn ($s) => strtoupper(trim((string) $s->code)));
        $users = User::all()->keyBy(fn ($u) => strtoupper(trim((string) $u->employee_code)));
        $defaultOffice = OfficeLocation::query()->where('is_active', true)->first();

        $matrixHeaderIdx = $this->findMatrixHeaderRowIndex($rows);
        if ($matrixHeaderIdx !== null) {
            return $this->importPiketMatrixRows(
                rows: $rows,
                headerIdx: $matrixHeaderIdx,
                shifts: $shifts,
                users: $users,
                defaultOffice: $defaultOffice,
                actorId: $actorId,
                fallbackYear: $fallbackYear,
                fallbackMonth: $fallbackMonth
            );
        }

        return $this->importPiketVerticalRows(
            rows: $rows,
            shifts: $shifts,
            users: $users,
            defaultOffice: $defaultOffice,
            actorId: $actorId
        );
    }

    /**
     * Read 2D rows from an uploaded .xlsx or .csv file.
     *
     * @return array<int, array<int, string>>
     */
    private function readSpreadsheetRows(string $filePath, ?string $originalExtension = null): array
    {
        $handle = @fopen($filePath, 'rb');
        $magic = $handle ? (string) fread($handle, 8) : '';
        if ($handle) {
            fclose($handle);
        }

        $ext = strtolower(trim((string) $originalExtension));

        // Legacy binary .xls (OLE2 compound file) is not supported natively without PhpSpreadsheet
        if (str_starts_with($magic, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") || $ext === 'xls') {
            throw new \RuntimeException('Format Excel lama (.xls) belum didukung langsung. Silakan Save As ke .xlsx atau .csv lalu upload kembali.');
        }

        // Native .xlsx detection via ZIP magic bytes (PK\x03\x04) or extension
        if (str_starts_with($magic, "PK\x03\x04") || $ext === 'xlsx') {
            return $this->readXlsxRows($filePath);
        }

        return $this->readCsvRows($filePath);
    }

    /**
     * Parse the first worksheet of an .xlsx archive using ZipArchive + SimpleXML.
     *
     * @return array<int, array<int, string>>
     */
    private function readXlsxRows(string $filePath): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi PHP ZipArchive tidak aktif untuk membaca file .xlsx. Silakan upload versi .csv.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('File .xlsx tidak dapat dibuka atau rusak. Silakan simpan ulang sebagai .xlsx atau .csv.');
        }

        $sharedStrings = [];
        $sharedXmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlStr !== false) {
            $sst = @simplexml_load_string($sharedXmlStr);
            if ($sst !== false) {
                $sst->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $siNodes = $sst->xpath('//s:si') ?: ($sst->xpath('//si') ?: $sst->si);
                foreach ($siNodes as $si) {
                    $sharedStrings[] = $this->extractXlsxText($si);
                }
            }
        }

        $sheetPath = $this->resolveFirstWorksheetPath($zip);
        $sheetXmlStr = $zip->getFromName($sheetPath);
        $zip->close();

        if ($sheetXmlStr === false) {
            throw new \RuntimeException('Worksheet pada file .xlsx tidak ditemukan.');
        }

        $sheetXml = @simplexml_load_string($sheetXmlStr);
        if ($sheetXml === false) {
            throw new \RuntimeException('Isi worksheet .xlsx tidak valid.');
        }

        $sheetXml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rowNodes = $sheetXml->xpath('//s:sheetData/s:row') ?: ($sheetXml->sheetData->row ?? []);

        $rows = [];
        foreach ($rowNodes as $rowNode) {
            $cells = [];
            $maxCol = -1;
            $sequentialCol = 0;

            foreach ($rowNode->c as $c) {
                $ref = (string) ($c['r'] ?? '');
                $colIdx = $this->xlsxRefToColIndex($ref, $sequentialCol);
                $sequentialCol = $colIdx + 1;
                $maxCol = max($maxCol, $colIdx);

                $type = (string) ($c['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $idx = (int) ($c->v ?? 0);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr' && isset($c->is)) {
                    $val = $this->extractXlsxText($c->is);
                } else {
                    $val = isset($c->v) ? (string) $c->v : '';
                }

                $cells[$colIdx] = $this->cleanCellValue($val);
            }

            if ($maxCol < 0) {
                $rows[] = [];
                continue;
            }

            $denseRow = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $denseRow[] = $cells[$i] ?? '';
            }
            $rows[] = $denseRow;
        }

        return $rows;
    }

    private function extractXlsxText(\SimpleXMLElement $node): string
    {
        $node->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $tNodes = $node->xpath('.//s:t');
        if ($tNodes === false || $tNodes === []) {
            $tNodes = $node->xpath('.//t') ?: [];
        }

        $text = '';
        foreach ($tNodes as $t) {
            $text .= (string) $t;
        }

        return $text;
    }

    /**
     * Resolve first worksheet XML path inside an .xlsx archive.
     */
    private function resolveFirstWorksheetPath(\ZipArchive $zip): string
    {
        $workbookXmlStr = $zip->getFromName('xl/workbook.xml');
        $relsXmlStr = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXmlStr !== false && $relsXmlStr !== false) {
            $wb = @simplexml_load_string($workbookXmlStr);
            $rels = @simplexml_load_string($relsXmlStr);
            if ($wb !== false && $rels !== false) {
                $wb->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $sheets = $wb->xpath('//s:sheets/s:sheet');
                $firstSheet = $sheets[0] ?? null;
                if ($firstSheet) {
                    $rAttrs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rid = (string) ($rAttrs['id'] ?? '');
                    if ($rid !== '') {
                        foreach ($rels->Relationship as $rel) {
                            if ((string) ($rel['Id'] ?? '') === $rid) {
                                $target = ltrim((string) ($rel['Target'] ?? ''), '/');
                                if (! str_starts_with($target, 'xl/')) {
                                    $target = 'xl/'.$target;
                                }
                                if ($zip->locateName($target) !== false) {
                                    return $target;
                                }
                            }
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * Convert an Excel cell coordinate like "AA5" into a zero-based column index.
     */
    private function xlsxRefToColIndex(string $ref, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)\d+$/i', trim($ref), $m)) {
            return $fallback;
        }

        $letters = strtoupper($m[1]);
        $col = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $col = ($col * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $col - 1);
    }

    /**
     * Parse CSV rows with automatic comma/semicolon delimiter detection.
     *
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $rawLines = file($filePath, FILE_IGNORE_NEW_LINES);
        if (empty($rawLines)) {
            return [];
        }

        // Detect delimiter across the first few non-empty lines
        $delimiter = ',';
        foreach (array_slice($rawLines, 0, 10) as $sampleLine) {
            $commaCount = substr_count($sampleLine, ',');
            $semiCount = substr_count($sampleLine, ';');
            if ($semiCount > $commaCount) {
                $delimiter = ';';
                break;
            }
            if ($commaCount > 0) {
                break;
            }
        }

        $rows = [];
        foreach ($rawLines as $lineIdx => $line) {
            if ($lineIdx === 0) {
                $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
            }
            $parsed = str_getcsv($line, $delimiter);
            $rows[] = array_map(fn ($v) => $this->cleanCellValue((string) $v), $parsed);
        }

        return $rows;
    }

    private function cleanCellValue(string $value): string
    {
        // Strip UTF-8 BOM, non-breaking spaces, and surrounding whitespace
        $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
        $cleaned = str_replace("\xC2\xA0", ' ', $cleaned);

        return trim($cleaned);
    }

    /**
     * Find row index of a monthly matrix header (e.g. No, Nama Karyawan, Kode, Divisi, 1, 2, ..., 31).
     *
     * @param  array<int, array<int, string>>  $rows
     */
    private function findMatrixHeaderRowIndex(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 20, true) as $rowIdx => $row) {
            $dayNumbersFound = [];
            foreach ($row as $cell) {
                if (preg_match('/^\d{1,2}$/', $cell)) {
                    $num = (int) $cell;
                    if ($num >= 1 && $num <= 31) {
                        $dayNumbersFound[$num] = true;
                    }
                }
            }

            // Matrix header always contains day columns 1..28+
            if (count($dayNumbersFound) >= 15 && isset($dayNumbersFound[1], $dayNumbersFound[2], $dayNumbersFound[15])) {
                return $rowIdx;
            }
        }

        return null;
    }

    /**
     * Import matrix-layout monthly schedule (e.g., No | Nama Karyawan | Kode | Divisi | 1..31).
     *
     * @param  array<int, array<int, string>>  $rows
     * @param  \Illuminate\Support\Collection<string, Shift>  $shifts
     * @param  \Illuminate\Support\Collection<string, User>  $users
     * @return array{total: int, imported: int, errors: array<string>}
     */
    private function importPiketMatrixRows(
        array $rows,
        int $headerIdx,
        $shifts,
        $users,
        ?OfficeLocation $defaultOffice,
        int $actorId,
        ?int $fallbackYear,
        ?int $fallbackMonth
    ): array {
        [$targetYear, $targetMonth] = $this->resolveMatrixYearMonth(
            topRows: array_slice($rows, 0, $headerIdx),
            fallbackYear: $fallbackYear,
            fallbackMonth: $fallbackMonth
        );

        $headerRow = $rows[$headerIdx] ?? [];
        $codeCol = null;
        $nameCol = null;
        $dayCols = [];

        foreach ($headerRow as $colIdx => $label) {
            $norm = strtolower(trim($label));
            if ($codeCol === null && in_array($norm, ['kode', 'kode_karyawan', 'kode karyawan', 'employee_code', 'nik'], true)) {
                $codeCol = $colIdx;
            } elseif ($nameCol === null && in_array($norm, ['nama', 'nama_karyawan', 'nama karyawan', 'employee_name'], true)) {
                $nameCol = $colIdx;
            } elseif (preg_match('/^\d{1,2}$/', $norm)) {
                $dayNum = (int) $norm;
                if ($dayNum >= 1 && $dayNum <= 31) {
                    $dayCols[$colIdx] = $dayNum;
                }
            }
        }

        if ($codeCol === null) {
            $codeCol = 2; // Standard matrix layout: No(0), Nama(1), Kode(2), Divisi(3)
        }

        $daysInMonth = Carbon::createFromDate($targetYear, $targetMonth, 1, 'Asia/Jakarta')->daysInMonth;
        $total = 0;
        $imported = 0;
        $errors = [];

        for ($r = $headerIdx + 1; $r < count($rows); $r++) {
            $row = $rows[$r];
            $excelRowNumber = $r + 1;

            $userCodeRaw = strtoupper(trim((string) ($row[$codeCol] ?? '')));
            $firstCell = strtoupper(trim((string) ($row[0] ?? '')));

            // Stop at footer legend section (e.g. "KODE SHIFT:")
            if (str_contains($firstCell, 'KODE SHIFT') || str_starts_with($firstCell, '•')) {
                break;
            }

            // Skip subheader row ("Hari") or blank separator rows
            $secondCell = strtolower(trim((string) ($row[1] ?? '')));
            if ($userCodeRaw === '' && ($secondCell === 'hari' || $secondCell === '')) {
                continue;
            }

            // Count whether row actually has any shift cells filled
            $hasAnyShiftCell = false;
            foreach ($dayCols as $colIdx => $dayNum) {
                if (trim((string) ($row[$colIdx] ?? '')) !== '') {
                    $hasAnyShiftCell = true;
                    break;
                }
            }

            if ($userCodeRaw === '' && ! $hasAnyShiftCell) {
                continue;
            }

            if ($userCodeRaw === '') {
                $errors[] = "Baris #{$excelRowNumber}: Kode karyawan kosong.";
                continue;
            }

            $user = $users->get($userCodeRaw);
            if (! $user) {
                $total++;
                $errors[] = "Baris #{$excelRowNumber}: Karyawan dengan kode '{$userCodeRaw}' tidak ditemukan.";
                continue;
            }

            foreach ($dayCols as $colIdx => $dayNum) {
                if ($dayNum > $daysInMonth) {
                    continue;
                }

                $rawShift = strtoupper(trim((string) ($row[$colIdx] ?? '')));
                if ($rawShift === '' || $rawShift === '-') {
                    continue;
                }

                $total++;
                $shift = $this->resolveShiftFromCode($rawShift, $shifts);
                if (! $shift) {
                    $errors[] = "Baris #{$excelRowNumber} tgl {$dayNum}: Kode shift '{$rawShift}' tidak dikenali.";
                    continue;
                }

                $dateStr = Carbon::createFromDate($targetYear, $targetMonth, $dayNum, 'Asia/Jakarta')->toDateString();

                MonthlySchedule::query()->updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'date' => $dateStr,
                    ],
                    [
                        'shift_id' => $shift->id,
                        'office_location_id' => $defaultOffice?->id,
                        'is_locked' => true,
                        'updated_by' => $actorId,
                    ]
                );

                $imported++;
            }
        }

        AuditLogger::record(
            action: 'schedule.piket_imported',
            newValues: ['imported' => $imported, 'total' => $total, 'format' => 'matrix', 'period' => sprintf('%04d-%02d', $targetYear, $targetMonth)],
            reason: "Import {$imported} jadwal piket (format matriks {$targetYear}-{$targetMonth})",
            actorId: $actorId
        );

        return ['total' => $total, 'imported' => $imported, 'errors' => $errors];
    }

    /**
     * Extract target year and month from top title/period rows of a matrix file, or fallback to period params.
     *
     * @param  array<int, array<int, string>>  $topRows
     * @return array{0: int, 1: int}
     */
    private function resolveMatrixYearMonth(array $topRows, ?int $fallbackYear, ?int $fallbackMonth): array
    {
        foreach ($topRows as $row) {
            foreach ($row as $cell) {
                $val = trim($cell);
                if ($val === '') {
                    continue;
                }

                // YYYY-MM-DD or YYYY-MM
                if (preg_match('/^(\d{4})-(\d{1,2})(?:-\d{1,2})?$/', $val, $m)) {
                    $y = (int) $m[1];
                    $mo = (int) $m[2];
                    if ($y >= 2020 && $y <= 2035 && $mo >= 1 && $mo <= 12) {
                        return [$y, $mo];
                    }
                }

                // DD/MM/YYYY or DD-MM-YYYY
                if (preg_match('/^\d{1,2}[\/-](\d{1,2})[\/-](\d{4})$/', $val, $m)) {
                    $mo = (int) $m[1];
                    $y = (int) $m[2];
                    if ($y >= 2020 && $y <= 2035 && $mo >= 1 && $mo <= 12) {
                        return [$y, $mo];
                    }
                }

                // Excel numeric serial date (years ~2000-2099: 36526..73050)
                if (is_numeric($val)) {
                    $serial = (float) $val;
                    if ($serial >= 36526 && $serial <= 73050) {
                        $dt = Carbon::create(1899, 12, 30, 0, 0, 0, 'Asia/Jakarta')->addDays((int) floor($serial));

                        return [(int) $dt->year, (int) $dt->month];
                    }
                }
            }
        }

        $now = now('Asia/Jakarta');

        return [
            $fallbackYear ?: (int) $now->year,
            $fallbackMonth ?: (int) $now->month,
        ];
    }

    /**
     * Resolve shift model from spreadsheet code with practical operational aliases (e.g. BJS -> BJ).
     *
     * @param  \Illuminate\Support\Collection<string, Shift>  $shifts
     */
    private function resolveShiftFromCode(string $rawCode, $shifts): ?Shift
    {
        $code = strtoupper(trim($rawCode));
        $direct = $shifts->get($code);
        if ($direct) {
            return $direct;
        }

        $aliases = [
            'BJS' => 'BJ',
            'VISIT SOREANG' => 'BJ',
            'SOREANG' => 'BJ',
            'LIBUR' => 'L',
            'OFF' => 'L',
            'PAGI' => 'P',
            'SIANG' => 'S',
            'SUBUH' => 'SB',
            'PIKET' => 'PK',
            'PIKET PAGI' => 'PK',
            'PIKET SIANG' => 'PA',
        ];

        $mapped = $aliases[$code] ?? null;

        return $mapped ? $shifts->get($mapped) : null;
    }

    /**
     * Import standard vertical template rows (tanggal, kode_karyawan, nama_karyawan, divisi, shift_code).
     *
     * @param  array<int, array<int, string>>  $rows
     * @param  \Illuminate\Support\Collection<string, Shift>  $shifts
     * @param  \Illuminate\Support\Collection<string, User>  $users
     * @return array{total: int, imported: int, errors: array<string>}
     */
    private function importPiketVerticalRows(
        array $rows,
        $shifts,
        $users,
        ?OfficeLocation $defaultOffice,
        int $actorId
    ): array {
        $header = array_shift($rows) ?: [];
        $headerMap = [];
        foreach ($header as $idx => $col) {
            $headerMap[strtolower(trim((string) $col, "\xEF\xBB\xBF \t\n\r\0\x0B"))] = $idx;
        }

        $dateIdx = $headerMap['tanggal'] ?? $headerMap['date'] ?? 0;
        $codeIdx = $headerMap['kode_karyawan'] ?? $headerMap['kode'] ?? $headerMap['employee_code'] ?? 1;
        $shiftIdx = $headerMap['shift_code'] ?? $headerMap['shift'] ?? $headerMap['kode_shift'] ?? 4;
        if (! isset($headerMap['shift_code']) && ! isset($headerMap['shift']) && ! isset($headerMap['kode_shift'])) {
            // Backward compatibility: if 5-col template without matching header keys, check col 4 (shift_code) or col 3
            $shiftIdx = count($header) >= 5 ? 4 : 3;
        }

        $imported = 0;
        $total = 0;
        $errors = [];

        foreach ($rows as $lineNum => $row) {
            if (count($row) < 3) {
                continue;
            }

            $allEmpty = true;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $allEmpty = false;
                    break;
                }
            }
            if ($allEmpty) {
                continue;
            }

            $total++;
            $dateRaw = trim((string) ($row[$dateIdx] ?? ''));
            $userCodeRaw = strtoupper(trim((string) ($row[$codeIdx] ?? '')));
            $shiftCodeRaw = strtoupper(trim((string) ($row[$shiftIdx] ?? 'PK')));

            if (empty($dateRaw) || empty($userCodeRaw)) {
                $errors[] = "Baris #".($lineNum + 2).": Tanggal atau kode karyawan kosong.";
                continue;
            }

            $user = $users->get($userCodeRaw);
            if (! $user) {
                $errors[] = "Baris #".($lineNum + 2).": Karyawan dengan kode '{$userCodeRaw}' tidak ditemukan.";
                continue;
            }

            $shift = $this->resolveShiftFromCode($shiftCodeRaw, $shifts);
            if (! $shift) {
                $shift = $shifts->get('PK') ?? $shifts->first();
            }

            try {
                $date = Carbon::parse($dateRaw)->toDateString();
            } catch (\Exception $e) {
                $errors[] = "Baris #".($lineNum + 2).": Format tanggal tidak valid '{$dateRaw}'.";
                continue;
            }

            MonthlySchedule::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'date' => $date,
                ],
                [
                    'shift_id' => $shift->id,
                    'office_location_id' => $defaultOffice?->id,
                    'is_locked' => true,
                    'updated_by' => $actorId,
                ]
            );

            $imported++;
        }

        AuditLogger::record(
            action: 'schedule.piket_imported',
            newValues: ['imported' => $imported, 'total' => $total, 'format' => 'vertical'],
            reason: "Import {$imported} jadwal piket dari file",
            actorId: $actorId
        );

        return ['total' => $total, 'imported' => $imported, 'errors' => $errors];
    }

    /**
     * Detect shift rule conflicts such as < 11 hours rest gap between consecutive shifts (§5.2).
     *
     * @return array<int, array{user_id: int, user_name: string, prev_date: string, next_date: string, prev_shift: string, next_shift: string, rest_hours: float}>
     */
    public function detectRestConflicts(int $year, int $month, float $minRestHours = 11.0): array
    {
        $schedules = MonthlySchedule::query()
            ->with(['user', 'shift'])
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->orderBy('user_id')
            ->orderBy('date')
            ->get()
            ->groupBy('user_id');

        $conflicts = [];

        foreach ($schedules as $userSchedules) {
            $prev = null;
            foreach ($userSchedules as $current) {
                if ($prev && $prev->shift && $current->shift && ! $prev->shift->is_day_off && ! $current->shift->is_day_off) {
                    if ($prev->date->copy()->addDay()->isSameDay($current->date) && $prev->shift->end_time && $current->shift->start_time) {
                        $prevEnd = Carbon::parse($prev->date->toDateString().' '.$prev->shift->end_time, 'Asia/Jakarta');
                        $nextStart = Carbon::parse($current->date->toDateString().' '.$current->shift->start_time, 'Asia/Jakarta');
                        $restHours = round($prevEnd->diffInMinutes($nextStart, false) / 60.0, 1);

                        if ($restHours < $minRestHours) {
                            $conflicts[] = [
                                'user_id' => $current->user_id,
                                'user_name' => $current->user ? $current->user->name : 'Karyawan',
                                'prev_date' => $prev->date->toDateString(),
                                'next_date' => $current->date->toDateString(),
                                'prev_shift' => $prev->shift->code.' (selesai '.$prev->shift->end_time.')',
                                'next_shift' => $current->shift->code.' (mulai '.$current->shift->start_time.')',
                                'rest_hours' => $restHours,
                            ];
                        }
                    }
                }
                $prev = $current;
            }
        }

        return $conflicts;
    }

    /**
     * Send shift reminders (§5.9):
     * 1) 1 hour before shift start (50 - 65 minutes before) to prompt attendance clock-in.
     * 2) 20 minutes before shift end (15 - 25 minutes before) to prompt attendance clock-out.
     *
     * @return array{
     *   clock_in_reminders: int,
     *   clock_out_reminders: int,
     *   total_notified: int,
     *   details: array<int, array<string, mixed>>
     * }
     */
    public function sendShiftReminders(?Carbon $officeNow = null, bool $force = false, ?int $userId = null, bool $test = false): array
    {
        $now = $officeNow ? $officeNow->copy()->setTimezone('Asia/Jakarta') : Carbon::now('Asia/Jakarta');
        $todayStr = $now->toDateString();

        $query = MonthlySchedule::query()
            ->with(['user', 'shift'])
            ->whereDate('date', $todayStr);

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $schedules = $query->get();

        $fcmService = app(FcmService::class);
        $clockInCount = 0;
        $clockOutCount = 0;
        $details = [];

        foreach ($schedules as $schedule) {
            $shift = $schedule->shift;
            $user = $schedule->user;

            // Skip invalid, inactive users or day off (§5.9)
            if (! $shift || ! $user || $shift->is_day_off || ! $user->is_active) {
                continue;
            }

            $effectiveStartTime = $schedule->effective_start_time ?? ($shift->start_time ? substr((string) $shift->start_time, 0, 5) : null);
            $effectiveEndTime = $schedule->effective_end_time ?? ($shift->end_time ? substr((string) $shift->end_time, 0, 5) : null);

            if (empty($effectiveStartTime) || empty($effectiveEndTime)) {
                continue;
            }

            // Skip employees on approved leave (§5.9)
            $onApprovedLeave = Leave::query()
                ->where('user_id', $user->id)
                ->where('status', 'approved')
                ->where('is_alpa_conversion', false)
                ->whereDate('start_date', '<=', $todayStr)
                ->whereDate('end_date', '>=', $todayStr)
                ->exists();

            if ($onApprovedLeave && ! $test) {
                continue;
            }

            $shiftStart = Carbon::parse($todayStr . ' ' . $effectiveStartTime, 'Asia/Jakarta');
            $shiftEnd = Carbon::parse($todayStr . ' ' . $effectiveEndTime, 'Asia/Jakarta');

            $minsToStart = $now->diffInMinutes($shiftStart, false);
            $minsToEnd = $now->diffInMinutes($shiftEnd, false);
            $shiftName = $schedule->isCustomHours() ? 'Custom Jam Kerja' : $shift->name;

            // 1. CLOCK-IN REMINDER: 1 jam sebelum masuk shift (window 50 - 65 menit, atau jika force <= 75 & >= 0, atau bypass jika test)
            $isClockInWindow = $test
                ? true
                : ($force ? ($minsToStart >= 0 && $minsToStart <= 75) : ($minsToStart >= 50 && $minsToStart <= 65));

            if ($isClockInWindow) {
                // Skip if employee already clocked in today (kecuali mode test)
                $alreadyClockedIn = ! $test && Attendance::query()
                    ->where('user_id', $user->id)
                    ->whereDate('date', $todayStr)
                    ->whereNotNull('clock_in_at')
                    ->exists();

                if (! $alreadyClockedIn) {
                    $dedupKey = "shift_reminder_in_{$user->id}_{$todayStr}_{$schedule->id}";
                    $alreadyNotified = ! $force && ! $test && (
                        Cache::has($dedupKey) ||
                        NotificationLog::query()
                            ->where('user_id', $user->id)
                            ->where('event_type', 'shift_reminder_clock_in')
                            ->whereDate('created_at', $todayStr)
                            ->exists()
                    );

                    if (! $alreadyNotified) {
                        AuditLogger::record(
                            action: 'notification.shift_reminder.clock_in',
                            auditable: $schedule,
                            newValues: ['shift' => $shift->code, 'mins_before_start' => $minsToStart],
                            reason: 'Pengingat otomatis 1 jam sebelum masuk shift (§5.9)',
                            actorId: $user->id
                        );

                        $title = "⏰ Pengingat Absen Masuk ({$shiftName})";
                        $body = "Halo {$user->name}, 1 jam lagi jadwal kerja Anda ({$shiftName}) dimulai pukul {$effectiveStartTime} WIB. Jangan lupa lakukan presensi masuk!";
                        $deepLink = url('/attendance');

                        $fcmService->sendToUsers(
                            $user->id,
                            'absen',
                            $title,
                            $body,
                            $deepLink,
                            [
                                'tag' => "shift-reminder-in-{$user->id}-{$todayStr}",
                                'type' => 'absen',
                                'shift_code' => (string) $shift->code,
                                'start_time' => (string) $effectiveStartTime,
                                'schedule_id' => (string) $schedule->id,
                            ]
                        );

                        NotificationLog::query()->create([
                            'user_id' => $user->id,
                            'channel' => 'fcm',
                            'event_type' => 'shift_reminder_clock_in',
                            'recipient' => $user->name . ' (' . ($user->email ?? $user->username) . ')',
                            'payload' => [
                                'title' => $title,
                                'body' => $body,
                                'shift_code' => $shift->code,
                                'shift_name' => $shiftName,
                                'start_time' => $effectiveStartTime,
                                'mins_before_start' => $minsToStart,
                                'deep_link' => $deepLink,
                            ],
                            'status' => 'sent',
                            'attempts' => 1,
                            'sent_at' => Carbon::now('Asia/Jakarta'),
                        ]);

                        Cache::put($dedupKey, true, now()->addHours(12));
                        $clockInCount++;
                        $details[] = [
                            'user_id' => $user->id,
                            'user_name' => $user->name,
                            'type' => 'clock_in',
                            'shift' => $shiftName,
                            'time' => $effectiveStartTime,
                            'mins_diff' => $minsToStart,
                        ];
                    }
                }
            }

            // 2. CLOCK-OUT REMINDER: 20 menit sebelum pulang shift (window 15 - 25 menit)
            $isClockOutWindow = $force ? ($minsToEnd >= 0 && $minsToEnd <= 35) : ($minsToEnd >= 15 && $minsToEnd <= 25);
            if ($isClockOutWindow) {
                // Skip if employee already clocked out today
                $alreadyClockedOut = Attendance::query()
                    ->where('user_id', $user->id)
                    ->whereDate('date', $todayStr)
                    ->whereNotNull('clock_out_at')
                    ->exists();

                if (! $alreadyClockedOut) {
                    $dedupKeyOut = "shift_reminder_out_{$user->id}_{$todayStr}_{$schedule->id}";
                    $alreadyNotifiedOut = ! $force && (
                        Cache::has($dedupKeyOut) ||
                        NotificationLog::query()
                            ->where('user_id', $user->id)
                            ->where('event_type', 'shift_reminder_clock_out')
                            ->whereDate('created_at', $todayStr)
                            ->exists()
                    );

                    if (! $alreadyNotifiedOut) {
                        AuditLogger::record(
                            action: 'notification.shift_reminder.clock_out',
                            auditable: $schedule,
                            newValues: ['shift' => $shift->code, 'mins_before_end' => $minsToEnd],
                            reason: 'Pengingat otomatis 20 menit sebelum pulang shift (§5.9)',
                            actorId: $user->id
                        );

                        $title = "⏰ Pengingat Absen Pulang ({$shiftName})";
                        $body = "Halo {$user->name}, jam kerja Anda ({$shiftName}) berakhir pukul {$effectiveEndTime} WIB. Jangan lupa lakukan presensi pulang!";
                        $deepLink = url('/attendance');

                        $fcmService->sendToUsers(
                            $user->id,
                            'absen',
                            $title,
                            $body,
                            $deepLink,
                            [
                                'tag' => "shift-reminder-out-{$user->id}-{$todayStr}",
                                'type' => 'absen',
                                'shift_code' => (string) $shift->code,
                                'end_time' => (string) $effectiveEndTime,
                                'schedule_id' => (string) $schedule->id,
                            ]
                        );

                        NotificationLog::query()->create([
                            'user_id' => $user->id,
                            'channel' => 'fcm',
                            'event_type' => 'shift_reminder_clock_out',
                            'recipient' => $user->name . ' (' . ($user->email ?? $user->username) . ')',
                            'payload' => [
                                'title' => $title,
                                'body' => $body,
                                'shift_code' => $shift->code,
                                'shift_name' => $shiftName,
                                'end_time' => $effectiveEndTime,
                                'mins_before_end' => $minsToEnd,
                                'deep_link' => $deepLink,
                            ],
                            'status' => 'sent',
                            'attempts' => 1,
                            'sent_at' => Carbon::now('Asia/Jakarta'),
                        ]);

                        Cache::put($dedupKeyOut, true, now()->addHours(12));
                        $clockOutCount++;
                        $details[] = [
                            'user_id' => $user->id,
                            'user_name' => $user->name,
                            'type' => 'clock_out',
                            'shift' => $shiftName,
                            'time' => $effectiveEndTime,
                            'mins_diff' => $minsToEnd,
                        ];
                    }
                }
            }
        }

        return [
            'total_schedules' => $schedules->count(),
            'clock_in_reminders' => $clockInCount,
            'clock_out_reminders' => $clockOutCount,
            'total_notified' => $clockInCount + $clockOutCount,
            'details' => $details,
        ];
    }
}
