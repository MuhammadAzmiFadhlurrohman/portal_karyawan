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
        $sharedXmlStr = $this->getZipEntryCaseInsensitive($zip, 'xl/sharedStrings.xml');
        if ($sharedXmlStr !== false) {
            $sharedStrings = $this->parseXlsxSharedStrings($sharedXmlStr);
        }

        $sheetPath = $this->resolveFirstWorksheetPath($zip);
        $sheetXmlStr = $this->getZipEntryCaseInsensitive($zip, $sheetPath);
        $zip->close();

        if ($sheetXmlStr === false) {
            throw new \RuntimeException('Worksheet pada file .xlsx tidak ditemukan.');
        }

        $dom = new \DOMDocument();
        $prevErrors = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($sheetXmlStr);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        if (! $loaded) {
            throw new \RuntimeException('Isi worksheet .xlsx tidak valid.');
        }

        $rows = [];
        foreach ($dom->getElementsByTagName('*') as $node) {
            if ($node->localName !== 'row') {
                continue;
            }

            $cells = [];
            $maxCol = -1;
            $sequentialCol = 0;

            foreach ($node->childNodes as $child) {
                if (! $child instanceof \DOMElement || $child->localName !== 'c') {
                    continue;
                }

                $ref = $child->getAttribute('r');
                $colIdx = $this->xlsxRefToColIndex($ref, $sequentialCol);
                $sequentialCol = $colIdx + 1;
                $maxCol = max($maxCol, $colIdx);

                $type = $child->getAttribute('t');
                $val = '';

                if ($type === 's') {
                    $idxStr = $this->getFirstDirectChildTextByLocalName($child, 'v');
                    $idx = (int) $idxStr;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $isNode = $this->getFirstDirectChildByLocalName($child, 'is');
                    $val = $isNode ? $this->extractDomElementTextExcludingRPh($isNode) : '';
                } else {
                    $val = $this->getFirstDirectChildTextByLocalName($child, 'v');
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

    /**
     * Parse sharedStrings.xml cleanly regardless of XML namespace prefix or Strict OOXML URI.
     *
     * @return array<int, string>
     */
    private function parseXlsxSharedStrings(string $xmlStr): array
    {
        $dom = new \DOMDocument();
        $prevErrors = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xmlStr);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        if (! $loaded) {
            return [];
        }

        $strings = [];
        foreach ($dom->getElementsByTagName('*') as $node) {
            if ($node->localName === 'si') {
                $strings[] = $this->extractDomElementTextExcludingRPh($node);
            }
        }

        return $strings;
    }

    private function extractDomElementTextExcludingRPh(\DOMElement $root): string
    {
        $text = '';
        foreach ($root->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                if ($child->localName === 'rPh') {
                    continue;
                }
                if ($child->localName === 't') {
                    $text .= $child->textContent;
                } else {
                    $text .= $this->extractDomElementTextExcludingRPh($child);
                }
            }
        }

        return $text;
    }

    private function getFirstDirectChildByLocalName(\DOMElement $parent, string $localName): ?\DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $localName) {
                return $child;
            }
        }

        return null;
    }

    private function getFirstDirectChildTextByLocalName(\DOMElement $parent, string $localName): string
    {
        $child = $this->getFirstDirectChildByLocalName($parent, $localName);

        return $child ? $child->textContent : '';
    }

    /**
     * Read a ZIP entry matching either exact or case-insensitive path.
     */
    private function getZipEntryCaseInsensitive(\ZipArchive $zip, string $path): string|false
    {
        $content = $zip->getFromName($path);
        if ($content !== false) {
            return $content;
        }

        $targetLower = strtolower($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && strtolower($name) === $targetLower) {
                return $zip->getFromIndex($i);
            }
        }

        return false;
    }

    /**
     * Resolve first worksheet XML path inside an .xlsx archive (namespace-agnostic).
     */
    private function resolveFirstWorksheetPath(\ZipArchive $zip): string
    {
        $workbookXmlStr = $this->getZipEntryCaseInsensitive($zip, 'xl/workbook.xml');
        $relsXmlStr = $this->getZipEntryCaseInsensitive($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbookXmlStr !== false && $relsXmlStr !== false) {
            $wbDom = new \DOMDocument();
            $relsDom = new \DOMDocument();
            $prevErrors = libxml_use_internal_errors(true);
            $wbOk = $wbDom->loadXML($workbookXmlStr);
            $relsOk = $relsDom->loadXML($relsXmlStr);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);

            if ($wbOk && $relsOk) {
                $rid = '';
                foreach ($wbDom->getElementsByTagName('*') as $node) {
                    if ($node->localName === 'sheet') {
                        foreach ($node->attributes as $attr) {
                            if ($attr->localName === 'id') {
                                $rid = $attr->value;
                                break 2;
                            }
                        }
                    }
                }

                if ($rid !== '') {
                    foreach ($relsDom->getElementsByTagName('*') as $rel) {
                        if ($rel->localName === 'Relationship' && $rel->getAttribute('Id') === $rid) {
                            $target = ltrim(str_replace('\\', '/', $rel->getAttribute('Target')), '/');
                            while (str_starts_with($target, '../')) {
                                $target = substr($target, 3);
                            }
                            if (! str_starts_with(strtolower($target), 'xl/')) {
                                $target = 'xl/'.$target;
                            }
                            if ($this->getZipEntryCaseInsensitive($zip, $target) !== false) {
                                return $target;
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
     * Parse CSV rows with automatic encoding (UTF-8/UTF-16), line-ending (\r\n/\r/\n), and delimiter (,/;/tab) detection.
     *
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $raw = file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            return [];
        }

        if (str_starts_with($raw, "\xFF\xFE")) {
            $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        // Normalize CRLF and classic Mac CR line endings
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $rawLines = explode("\n", $raw);

        // Detect delimiter across the first few non-empty lines
        $delimiter = ',';
        foreach (array_slice($rawLines, 0, 10) as $sampleLine) {
            $commaCount = substr_count($sampleLine, ',');
            $semiCount = substr_count($sampleLine, ';');
            $tabCount = substr_count($sampleLine, "\t");
            if ($semiCount > $commaCount && $semiCount >= $tabCount) {
                $delimiter = ';';
                break;
            }
            if ($tabCount > $commaCount && $tabCount > $semiCount) {
                $delimiter = "\t";
                break;
            }
            if ($commaCount > 0) {
                break;
            }
        }

        $rows = [];
        foreach ($rawLines as $line) {
            if ($line === '') {
                continue;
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
        foreach (array_slice($rows, 0, 25, true) as $rowIdx => $row) {
            $dayNumbersFound = [];
            $hasCodeHeader = false;
            $hasNameHeader = false;

            foreach ($row as $cell) {
                $norm = strtolower(trim((string) $cell));
                if (in_array($norm, ['kode', 'kode_karyawan', 'kode karyawan', 'employee_code', 'nik'], true)) {
                    $hasCodeHeader = true;
                } elseif (in_array($norm, ['nama', 'nama_karyawan', 'nama karyawan', 'employee_name'], true)) {
                    $hasNameHeader = true;
                }

                $dayNum = $this->parseMatrixDayHeaderNumber((string) $cell);
                if ($dayNum !== null) {
                    $dayNumbersFound[$dayNum] = true;
                }
            }

            if (count($dayNumbersFound) >= 15 && isset($dayNumbersFound[1], $dayNumbersFound[2], $dayNumbersFound[15])) {
                return $rowIdx;
            }

            if ($hasCodeHeader && $hasNameHeader && count($row) >= 10) {
                return $rowIdx;
            }
        }

        return null;
    }

    private function parseMatrixDayHeaderNumber(string $rawCell): ?int
    {
        $val = trim($rawCell);
        if ($val === '') {
            return null;
        }

        if (preg_match('/^(?:tgl|tanggal)?\s*(\d{1,2})(?:\.0+)?$/i', $val, $m)) {
            $num = (int) $m[1];

            return ($num >= 1 && $num <= 31) ? $num : null;
        }

        if (preg_match('/^\d{4}-\d{1,2}-(\d{1,2})$/', $val, $m)) {
            $num = (int) $m[1];

            return ($num >= 1 && $num <= 31) ? $num : null;
        }

        if (is_numeric($val)) {
            $serial = (float) $val;
            if ($serial >= 36526 && $serial <= 73050) {
                $dt = Carbon::create(1899, 12, 30, 0, 0, 0, 'Asia/Jakarta')->addDays((int) floor($serial));

                return (int) $dt->day;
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
        $divCol = null;
        $dayCols = [];

        foreach ($headerRow as $colIdx => $label) {
            $norm = strtolower(trim($label));
            if ($codeCol === null && in_array($norm, ['kode', 'kode_karyawan', 'kode karyawan', 'employee_code', 'nik'], true)) {
                $codeCol = $colIdx;
            } elseif ($nameCol === null && in_array($norm, ['nama', 'nama_karyawan', 'nama karyawan', 'employee_name'], true)) {
                $nameCol = $colIdx;
            } elseif ($divCol === null && in_array($norm, ['divisi', 'division', 'bagian'], true)) {
                $divCol = $colIdx;
            } else {
                $dayNum = $this->parseMatrixDayHeaderNumber($label);
                if ($dayNum !== null) {
                    $dayCols[$colIdx] = $dayNum;
                }
            }
        }

        if ($codeCol === null) {
            $codeCol = 2; // Standard matrix layout: No(0), Nama(1), Kode(2), Divisi(3)
        }

        $daysInMonth = Carbon::createFromDate($targetYear, $targetMonth, 1, 'Asia/Jakarta')->daysInMonth;

        if (count($dayCols) < 15) {
            $startDayCol = max(array_filter([$codeCol, $nameCol, $divCol], fn ($v) => $v !== null)) + 1;
            $dayCols = [];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dayCols[$startDayCol + $d - 1] = $d;
            }
        }
        $total = 0;
        $imported = 0;
        $errors = [];
        $excelRowOrderIds = [];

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

            if (! in_array($user->id, $excelRowOrderIds, true)) {
                $excelRowOrderIds[] = $user->id;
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

                $this->upsertImportedScheduleSlot(
                    userId: $user->id,
                    dateStr: $dateStr,
                    shiftId: $shift->id,
                    officeLocationId: $defaultOffice?->id,
                    actorId: $actorId
                );

                $imported++;
            }
        }

        if (! empty($excelRowOrderIds)) {
            foreach ($excelRowOrderIds as $pos => $uid) {
                User::query()->whereKey($uid)->update(['schedule_order' => $pos + 1]);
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

            $this->upsertImportedScheduleSlot(
                userId: $user->id,
                dateStr: $date,
                shiftId: $shift->id,
                officeLocationId: $defaultOffice?->id,
                actorId: $actorId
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

    private function upsertImportedScheduleSlot(
        int $userId,
        string $dateStr,
        int $shiftId,
        ?int $officeLocationId,
        int $actorId
    ): void {
        $existing = MonthlySchedule::query()
            ->where('user_id', $userId)
            ->whereDate('date', $dateStr)
            ->first();

        if ($existing) {
            $existing->update([
                'shift_id' => $shiftId,
                'office_location_id' => $officeLocationId,
                'is_locked' => true,
                'updated_by' => $actorId,
            ]);

            return;
        }

        MonthlySchedule::query()->create([
            'user_id' => $userId,
            'date' => $dateStr,
            'shift_id' => $shiftId,
            'office_location_id' => $officeLocationId,
            'is_locked' => true,
            'updated_by' => $actorId,
        ]);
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

            // Skip invalid, inactive, attendance-exempt users or day off (§5.9)
            if (! $shift || ! $user || $shift->is_day_off || ! $user->is_active || ! $user->is_attendance_active) {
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

    /**
     * Build monthly matrix template rows matching the operational spreadsheet format.
     *
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return array{rows: array<int, array<int, string|int>>, days_in_month: int, weekend_cols: array<int, bool>}
     */
    public function buildPiketMatrixTemplateRows(int $year, int $month, ?string $divisionLabel, $users): array
    {
        $firstDay = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta');
        $daysInMonth = $firstDay->daysInMonth;
        $periodDateStr = $firstDay->toDateString();
        $divUpper = strtoupper(trim((string) ($divisionLabel ?: 'SEMUA DIVISI')));
        if ($divUpper === 'ALL') {
            $divUpper = 'SEMUA DIVISI';
        }

        $dayShortNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        $headerRow = ['No', 'Nama Karyawan', 'Kode', 'Divisi'];
        $dayNameRow = ['', 'Hari', '', ''];
        $weekendCols = [];

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $cDate = Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
            $headerRow[] = $d;
            $dayNameRow[] = $dayShortNames[$cDate->dayOfWeek];
            $weekendCols[3 + $d] = $cDate->isWeekend();
        }

        $rows = [];
        $rows[] = ["JADWAL PIKET BULANAN - {$divUpper}"];
        $rows[] = [$periodDateStr];
        $rows[] = [];
        $rows[] = $headerRow;
        $rows[] = $dayNameRow;

        foreach ($users->values() as $idx => $u) {
            $empRow = [
                $idx + 1,
                (string) $u->name,
                (string) ($u->employee_code ?: "KR{$u->id}"),
                (string) ($u->division ?: 'Umum'),
            ];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $empRow[] = '';
            }
            $rows[] = $empRow;
        }

        $rows[] = [];
        $rows[] = [];
        $rows[] = ['KODE SHIFT:'];
        $rows[] = ['   • SB = Subuh (06:00 - 15:00)'];
        $rows[] = ['   • S  = Siang (13:00 - 21:00)'];
        $rows[] = ['   • P  = Piket Hari Libur / Pagi (08:15 - 17:00)'];
        $rows[] = ['   • PK = Piket Pagi (08:15 - 17:00)'];
        $rows[] = ['   • PA = Piket Siang (13:00 - 21:00)'];
        $rows[] = ['   • BJS = Visit Soreang (08:15 - 17:00)'];
        $rows[] = ['   • L  = Libur'];

        return [
            'rows' => $rows,
            'days_in_month' => $daysInMonth,
            'weekend_cols' => $weekendCols,
        ];
    }

    /**
     * Write a clean formatted .xlsx matrix workbook to a temporary file path and return that path.
     *
     * @param  \Illuminate\Support\Collection<int, User>  $users
     */
    public function createPiketMatrixXlsxFile(int $year, int $month, ?string $divisionLabel, $users): string
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi PHP ZipArchive tidak tersedia untuk membuat file .xlsx.');
        }

        $template = $this->buildPiketMatrixTemplateRows($year, $month, $divisionLabel, $users);
        $rows = $template['rows'];
        $daysInMonth = $template['days_in_month'];
        $weekendCols = $template['weekend_cols'];
        $headerRowIdx = 3;
        $dayNameRowIdx = 4;
        $firstEmpRowIdx = 5;
        $lastEmpRowIdx = 5 + $users->count() - 1;

        $sharedStrings = [];
        $sharedStringMap = [];
        $internString = static function (string $str) use (&$sharedStrings, &$sharedStringMap): int {
            if (isset($sharedStringMap[$str])) {
                return $sharedStringMap[$str];
            }
            $idx = count($sharedStrings);
            $sharedStrings[] = $str;
            $sharedStringMap[$str] = $idx;

            return $idx;
        };

        $escapeXml = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $sheetRowsXml = '';
        foreach ($rows as $rIdx => $row) {
            $excelRowNum = $rIdx + 1;
            $isTitleRow = ($rIdx === 0);
            $isHeaderRow = ($rIdx === $headerRowIdx);
            $isDayNameRow = ($rIdx === $dayNameRowIdx);
            $isEmpRow = ($rIdx >= $firstEmpRowIdx && $rIdx <= $lastEmpRowIdx);
            $isLegendTitle = ($row !== [] && ($row[0] ?? '') === 'KODE SHIFT:');

            $cellsXml = '';
            foreach ($row as $cIdx => $cellVal) {
                $colRef = $this->colIndexToXlsxLetters($cIdx) . $excelRowNum;
                $isWeekendCol = $weekendCols[$cIdx] ?? false;

                $styleId = 0;
                if ($isTitleRow || $isLegendTitle) {
                    $styleId = 1;
                } elseif ($isHeaderRow) {
                    $styleId = $isWeekendCol ? 3 : 2;
                } elseif ($isDayNameRow) {
                    $styleId = $isWeekendCol ? 4 : 5;
                } elseif ($isEmpRow) {
                    if ($cIdx === 0 || $cIdx === 2 || $cIdx >= 4) {
                        $styleId = $isWeekendCol ? 8 : 7;
                    } else {
                        $styleId = 6;
                    }
                }

                if ($cellVal === '' && ! $isEmpRow && ! $isDayNameRow) {
                    continue;
                }

                if (is_int($cellVal)) {
                    $cellsXml .= "<c r=\"{$colRef}\" s=\"{$styleId}\"><v>{$cellVal}</v></c>";
                } elseif ($cellVal === '') {
                    $cellsXml .= "<c r=\"{$colRef}\" s=\"{$styleId}\"/>";
                } else {
                    $sIdx = $internString((string) $cellVal);
                    $cellsXml .= "<c r=\"{$colRef}\" t=\"s\" s=\"{$styleId}\"><v>{$sIdx}</v></c>";
                }
            }

            if ($cellsXml !== '') {
                $heightAttr = $isTitleRow ? ' ht="22" customHeight="1"' : (($isHeaderRow || $isDayNameRow) ? ' ht="20" customHeight="1"' : ($isEmpRow ? ' ht="19" customHeight="1"' : ''));
                $sheetRowsXml .= "<row r=\"{$excelRowNum}\"{$heightAttr}>{$cellsXml}</row>";
            }
        }

        $totalDayCols = 4 + $daysInMonth;
        $colsXml = '<cols>'
            . '<col min="1" max="1" width="5" customWidth="1"/>'
            . '<col min="2" max="2" width="28" customWidth="1"/>'
            . '<col min="3" max="3" width="12" customWidth="1"/>'
            . '<col min="4" max="4" width="14" customWidth="1"/>'
            . "<col min=\"5\" max=\"{$totalDayCols}\" width=\"6\" customWidth=\"1\"/>"
            . '</cols>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane xSplit="4" ySplit="5" topLeftCell="E6" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
            . $colsXml
            . "<sheetData>{$sheetRowsXml}</sheetData>"
            . '</worksheet>';

        $sstItemsXml = '';
        foreach ($sharedStrings as $str) {
            $sstItemsXml .= '<si><t xml:space="preserve">' . $escapeXml($str) . '</t></si>';
        }
        $sstCount = count($sharedStrings);
        $sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . "<sst xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" count=\"{$sstCount}\" uniqueCount=\"{$sstCount}\">{$sstItemsXml}</sst>";

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF1E293B"/></font>'
            . '<font><b/><sz val="12"/><name val="Calibri"/><color rgb="FF155E63"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF9F1239"/></font>'
            . '</fonts>'
            . '<fills count="6">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF155E63"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFBE123C"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFE4E6"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="9">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $tmpPath = tempnam(sys_get_temp_dir(), 'piket_tpl_') . '.xlsx';
        $zip = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip .xlsx.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Jadwal Piket" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $tmpPath;
    }

    private function colIndexToXlsxLetters(int $index): string
    {
        $letters = '';
        $n = $index;
        while ($n >= 0) {
            $letters = chr(ord('A') + ($n % 26)) . $letters;
            $n = intdiv($n, 26) - 1;
        }

        return $letters;
    }
}
