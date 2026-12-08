<?php

namespace App\Modules\Attendance\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Leave;
use App\Models\MonthlySchedule;
use App\Models\User;
use App\Modules\Attendance\Services\DeductionService;
use App\Modules\Attendance\Services\LeaveService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeAttendanceRecapController extends Controller
{
    /**
     * Display the employee attendance recap dashboard for HRD & Admin.
     * Replicates the layout in reference image 1.
     */
    public function index(Request $request, DeductionService $deductionService, LeaveService $leaveService): View
    {
        $actor = $request->user();
        if (! $actor || ! $actor->hasRole(['super_admin', 'admin', 'hrd', 'ceo'])) {
            abort(403, 'Akses rekap absensi karyawan hanya untuk HRD, Administrator, dan Direksi.');
        }

        $data = $this->buildRecapData($request);

        return view('attendance.employee_recap.index', $data);
    }

    /**
     * Export monthly employee attendance recap to a styled Excel (.xlsx) file.
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $actor = $request->user();
        if (! $actor || ! $actor->hasRole(['super_admin', 'admin', 'hrd', 'ceo'])) {
            abort(403, 'Akses export rekap absensi hanya untuk HRD, Administrator, dan Direksi.');
        }

        if (! class_exists(\ZipArchive::class)) {
            abort(500, 'Ekstensi PHP ZipArchive tidak tersedia untuk membuat file Excel (.xlsx).');
        }

        $data = $this->buildRecapData($request);
        $year = $data['year'];
        $month = $data['month'];

        $monthLabel = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->locale('id')->translatedFormat('F Y');
        $printedAt = now('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') . ' WIB';

        $xlsxPath = $this->generateRecapXlsxFile($data, $monthLabel, $printedAt);
        $monthPadded = sprintf('%02d', $month);
        $filename = "rekap-absensi-karyawan-{$year}-{$monthPadded}.xlsx";

        return response()->download(
            $xlsxPath,
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    /**
     * Build monthly recap data shared between index view and Excel export.
     *
     * @return array<string, mixed>
     */
    private function buildRecapData(Request $request): array
    {
        $now = now('Asia/Jakarta');
        $year = (int) $request->integer('year', (int) $now->format('Y'));
        $month = (int) $request->integer('month', (int) $now->format('n'));
        $search = trim((string) $request->input('q', ''));

        // Query active & attendance-required employees
        $employeesQuery = User::query()
            ->where('is_active', true)
            ->attendanceActive()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('employee_code', 'like', "%{$search}%")
                        ->orWhere('division', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');

        $employees = $employeesQuery->get();
        $employeeIds = $employees->pluck('id')->all();

        // Calculate working days in selected month (count of distinct days where schedules exist or general work days)
        $scheduledDaysCount = MonthlySchedule::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->distinct('date')
            ->count('date');

        if ($scheduledDaysCount === 0) {
            $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;
            $scheduledDaysCount = 0;
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $cDate = Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
                if (! $cDate->isSunday()) {
                    $scheduledDaysCount++;
                }
            }
        }

        // 1. Bulk Query Attendances for all employees this month
        $attendancesGrouped = Attendance::query()
            ->whereIn('user_id', $employeeIds)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get()
            ->groupBy('user_id');

        // 2. Bulk Query Approved Leaves for all employees
        $allLeaves = Leave::query()
            ->whereIn('user_id', $employeeIds)
            ->where('status', 'approved')
            ->whereYear('start_date', $year)
            ->get();

        $monthLeaves = $allLeaves->filter(function ($l) use ($month) {
            return Carbon::parse($l->start_date)->month == $month;
        });

        $leavesGroupedByUser = $allLeaves->groupBy('user_id');

        // 3. Bulk Query Leave Balances
        $balancesGrouped = \App\Models\LeaveBalance::query()
            ->whereIn('user_id', $employeeIds)
            ->where('year', $year)
            ->get()
            ->keyBy('user_id');

        // Summary metrics
        $totalEmployees = $employees->count();
        $totalPresentAll = 0;
        $totalCutiApprovedAll = $monthLeaves->where('is_alpa_conversion', false)->count();
        $totalPotonganAll = 0.0;

        // Rates
        $asOf = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->endOfMonth();
        $lateFeePerMinute = \App\Services\SystemSettingService::getFloat('attendance.late_fee_per_minute', 250.0, $asOf);
        $dailyMaxLateFee = \App\Services\SystemSettingService::getFloat('attendance.daily_max_late_fee', 50000.0, $asOf);
        $defaultAlpaFee = \App\Services\SystemSettingService::getFloat('attendance.default_alpa_fee', 25000.0, $asOf);

        // Employee Cards Data
        $cards = [];
        foreach ($employees as $emp) {
            $userAttendances = $attendancesGrouped->get($emp->id, collect());
            $hadirCount = $userAttendances->filter(fn ($a) => $a->status === 'present' || ($a->status === 'incomplete' && (int) $a->late_minutes === 0))->count();
            $terlambatCount = $userAttendances->filter(fn ($a) => $a->status === 'late' || ($a->status === 'incomplete' && (int) $a->late_minutes > 0))->count();
            $alpaCount = $userAttendances->whereIn('status', ['absent', 'alpa'])->count();

            // Calculate Fast Deductions (honor manual admin override when set)
            $lateDeduction = 0.0;
            $alpaDeduction = 0.0;
            $userAlpaRate = $emp->potongan_alpa !== null ? (float) $emp->potongan_alpa : $defaultAlpaFee;
            $hasManualAlpaOverride = false;
            foreach ($userAttendances as $attItem) {
                if ($attItem->manual_deduction !== null) {
                    $manualAmt = max(0.0, round((float) $attItem->manual_deduction, 2));
                    if ($attItem->status === 'absent') {
                        $alpaDeduction += $manualAmt;
                        $hasManualAlpaOverride = true;
                    } else {
                        $lateDeduction += $manualAmt;
                    }
                } elseif ($attItem->status === 'late' && $attItem->attendance_type !== 'remote' && $attItem->late_minutes > 0) {
                    $lateDeduction += min($dailyMaxLateFee, round($attItem->late_minutes * $lateFeePerMinute, 2));
                }
            }

            if (! $hasManualAlpaOverride) {
                $alpaDeduction = round($alpaCount * $userAlpaRate, 2);
            }
            $grandTotalPotongan = round($lateDeduction + $alpaDeduction, 2);

            // Leave Balance
            $userBal = $balancesGrouped->get($emp->id);
            $sisaCuti = $userBal ? max(0, (int) $userBal->remaining_days) : 12;

            // Cuti Terpakai in Year
            $userYearLeaves = $leavesGroupedByUser->get($emp->id, collect());
            $cutiTerpakai = (int) $userYearLeaves->sum('working_days');

            $totalPresentAll += ($hadirCount + $terlambatCount);
            $totalPotonganAll += $grandTotalPotongan;

            $cards[] = [
                'user' => $emp,
                'hadir' => $hadirCount,
                'terlambat' => $terlambatCount,
                'alpa' => $alpaCount,
                'sisa_cuti' => $sisaCuti,
                'cuti_terpakai' => $cutiTerpakai,
                'late_potongan' => round($lateDeduction, 2),
                'alpa_potongan' => $alpaDeduction,
                'total_potongan' => $grandTotalPotongan,
            ];
        }

        $avgKehadiran = $totalEmployees > 0 ? round($totalPresentAll / $totalEmployees, 1) : 0;

        return [
            'year' => $year,
            'month' => $month,
            'search' => $search,
            'scheduledDaysCount' => $scheduledDaysCount,
            'totalEmployees' => $totalEmployees,
            'avgKehadiran' => $avgKehadiran,
            'totalCutiApprovedAll' => $totalCutiApprovedAll,
            'totalPotonganAll' => $totalPotonganAll,
            'cards' => $cards,
        ];
    }

    /**
     * Build a styled, corporate-ready .xlsx workbook for the monthly employee attendance recap.
     *
     * @param  array<string, mixed>  $data
     */
    private function generateRecapXlsxFile(array $data, string $monthLabel, string $printedAt): string
    {
        $sharedStrings = [];
        $sharedStringMap = [];
        $intern = static function (string $str) use (&$sharedStrings, &$sharedStringMap): int {
            if (isset($sharedStringMap[$str])) {
                return $sharedStringMap[$str];
            }
            $idx = count($sharedStrings);
            $sharedStrings[] = $str;
            $sharedStringMap[$str] = $idx;

            return $idx;
        };

        $escapeXml = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $colLetters = static function (int $index): string {
            $letters = '';
            $n = $index;
            while ($n >= 0) {
                $letters = chr(ord('A') + ($n % 26)) . $letters;
                $n = intdiv($n, 26) - 1;
            }

            return $letters;
        };

        $strCell = static function (string $ref, string $val, int $style) use ($intern): string {
            $sIdx = $intern($val);

            return "<c r=\"{$ref}\" t=\"s\" s=\"{$style}\"><v>{$sIdx}</v></c>";
        };
        $numCell = static function (string $ref, int|float $val, int $style): string {
            return "<c r=\"{$ref}\" s=\"{$style}\"><v>{$val}</v></c>";
        };
        $formulaCell = static function (string $ref, string $formula, int $style): string {
            return "<c r=\"{$ref}\" s=\"{$style}\"><f>{$formula}</f></c>";
        };

        $rowsXml = '';

        // Row 1: Corporate Title Banner (A1:M1)
        $r1 = '';
        for ($c = 0; $c < 13; $c++) {
            $ref = $colLetters($c) . '1';
            $r1 .= $c === 0
                ? $strCell($ref, 'REKAP ABSENSI KARYAWAN — PT. MSN', 1)
                : "<c r=\"{$ref}\" s=\"1\"/>";
        }
        $rowsXml .= "<row r=\"1\" ht=\"30\" customHeight=\"1\">{$r1}</row>";

        // Row 2: Subtitle Banner (A2:M2)
        $r2 = '';
        $subtitle = "Periode: {$monthLabel}   |   Hari Kerja: {$data['scheduledDaysCount']} hari   |   Dicetak: {$printedAt}";
        for ($c = 0; $c < 13; $c++) {
            $ref = $colLetters($c) . '2';
            $r2 .= $c === 0
                ? $strCell($ref, $subtitle, 2)
                : "<c r=\"{$ref}\" s=\"2\"/>";
        }
        $rowsXml .= "<row r=\"2\" ht=\"21\" customHeight=\"1\">{$r2}</row>";

        // Row 3: Spacer
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';

        // Row 4: KPI Summary Strip (A4:M4)
        $r4 = $strCell('A4', 'Total Karyawan:', 3)
            . $strCell('B4', '', 3)
            . $numCell('C4', (int) $data['totalEmployees'], 4)
            . $strCell('D4', 'Rata-rata Hadir:', 3)
            . $numCell('E4', (float) $data['avgKehadiran'], 16)
            . $strCell('F4', 'Cuti Disetujui:', 3)
            . $strCell('G4', '', 3)
            . $numCell('H4', (int) $data['totalCutiApprovedAll'], 4)
            . $strCell('I4', 'Total Potongan:', 3)
            . $strCell('J4', '', 3)
            . $numCell('K4', (float) $data['totalPotonganAll'], 5)
            . $strCell('L4', '', 5)
            . $strCell('M4', '', 5);
        $rowsXml .= "<row r=\"4\" ht=\"22\" customHeight=\"1\">{$r4}</row>";

        // Row 5: Spacer
        $rowsXml .= '<row r="5" ht="10" customHeight="1"/>';

        // Row 6: Table Column Headers
        $headers = [
            'No',
            'Kode',
            'Nama Karyawan',
            'Divisi',
            'Jabatan',
            'Hadir',
            'Terlambat',
            'Alpa',
            'Cuti Terpakai',
            'Sisa Cuti',
            'Potongan Terlambat',
            'Potongan Alpa',
            'Total Potongan',
        ];
        $r6 = '';
        foreach ($headers as $cIdx => $hText) {
            $r6 .= $strCell($colLetters($cIdx) . '6', $hText, 6);
        }
        $rowsXml .= "<row r=\"6\" ht=\"26\" customHeight=\"1\">{$r6}</row>";

        // Data Rows starting at Row 7
        $startRow = 7;
        $currentRow = $startRow;
        $cards = $data['cards'];

        foreach ($cards as $idx => $card) {
            /** @var User $emp */
            $emp = $card['user'];
            $isAlt = ($idx % 2 === 1);

            $sCenter = $isAlt ? 8 : 7;
            $sLeft = $isAlt ? 10 : 9;
            $sCurrency = $isAlt ? 12 : 11;
            $sTotalCur = $card['total_potongan'] > 0 ? 14 : ($isAlt ? 12 : 11);
            $sAlpa = $card['alpa'] > 0 ? 13 : $sCenter;

            $rowCells = ''
                . $numCell("A{$currentRow}", $idx + 1, $sCenter)
                . $strCell("B{$currentRow}", (string) ($emp->employee_code ?: ('KR' . $emp->id)), $sCenter)
                . $strCell("C{$currentRow}", strtoupper((string) $emp->name), $sLeft)
                . $strCell("D{$currentRow}", (string) ($emp->division ?: 'Umum'), $sLeft)
                . $strCell("E{$currentRow}", (string) ($emp->position ?: 'Staff'), $sLeft)
                . $numCell("F{$currentRow}", (int) $card['hadir'], $sCenter)
                . $numCell("G{$currentRow}", (int) $card['terlambat'], $sCenter)
                . $numCell("H{$currentRow}", (int) $card['alpa'], $sAlpa)
                . $numCell("I{$currentRow}", (int) $card['cuti_terpakai'], $sCenter)
                . $numCell("J{$currentRow}", (int) $card['sisa_cuti'], $sCenter)
                . $numCell("K{$currentRow}", (float) $card['late_potongan'], $sCurrency)
                . $numCell("L{$currentRow}", (float) $card['alpa_potongan'], $sCurrency)
                . $numCell("M{$currentRow}", (float) $card['total_potongan'], $sTotalCur);

            $rowsXml .= "<row r=\"{$currentRow}\" ht=\"21\" customHeight=\"1\">{$rowCells}</row>";
            $currentRow++;
        }

        $lastDataRow = max($startRow, $currentRow - 1);
        $totalRow = $currentRow;

        // Totals Footer Row with SUM formulas
        if (count($cards) > 0) {
            $rTot = ''
                . $strCell("A{$totalRow}", 'TOTAL KESELURUHAN', 15)
                . "<c r=\"B{$totalRow}\" s=\"15\"/>"
                . "<c r=\"C{$totalRow}\" s=\"15\"/>"
                . "<c r=\"D{$totalRow}\" s=\"15\"/>"
                . "<c r=\"E{$totalRow}\" s=\"15\"/>"
                . $formulaCell("F{$totalRow}", "SUM(F{$startRow}:F{$lastDataRow})", 15)
                . $formulaCell("G{$totalRow}", "SUM(G{$startRow}:G{$lastDataRow})", 15)
                . $formulaCell("H{$totalRow}", "SUM(H{$startRow}:H{$lastDataRow})", 15)
                . $formulaCell("I{$totalRow}", "SUM(I{$startRow}:I{$lastDataRow})", 15)
                . $formulaCell("J{$totalRow}", "SUM(J{$startRow}:J{$lastDataRow})", 15)
                . $formulaCell("K{$totalRow}", "SUM(K{$startRow}:K{$lastDataRow})", 17)
                . $formulaCell("L{$totalRow}", "SUM(L{$startRow}:L{$lastDataRow})", 17)
                . $formulaCell("M{$totalRow}", "SUM(M{$startRow}:M{$lastDataRow})", 17);
            $rowsXml .= "<row r=\"{$totalRow}\" ht=\"24\" customHeight=\"1\">{$rTot}</row>";
        }

        $colsXml = '<cols>'
            . '<col min="1" max="1" width="5" customWidth="1"/>'
            . '<col min="2" max="2" width="12" customWidth="1"/>'
            . '<col min="3" max="3" width="28" customWidth="1"/>'
            . '<col min="4" max="4" width="20" customWidth="1"/>'
            . '<col min="5" max="5" width="20" customWidth="1"/>'
            . '<col min="6" max="6" width="9" customWidth="1"/>'
            . '<col min="7" max="7" width="11" customWidth="1"/>'
            . '<col min="8" max="8" width="9" customWidth="1"/>'
            . '<col min="9" max="9" width="13" customWidth="1"/>'
            . '<col min="10" max="10" width="11" customWidth="1"/>'
            . '<col min="11" max="11" width="19" customWidth="1"/>'
            . '<col min="12" max="12" width="16" customWidth="1"/>'
            . '<col min="13" max="13" width="19" customWidth="1"/>'
            . '</cols>';

        $merges = [
            'A1:M1',
            'A2:M2',
            'A4:B4',
            'F4:G4',
            'I4:J4',
            'K4:M4',
        ];
        if (count($cards) > 0) {
            $merges[] = "A{$totalRow}:E{$totalRow}";
        }
        $mergeXml = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $m) {
            $mergeXml .= "<mergeCell ref=\"{$m}\"/>";
        }
        $mergeXml .= '</mergeCells>';

        $autoFilterXml = "<autoFilter ref=\"A6:M{$lastDataRow}\"/>";

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="6" topLeftCell="A7" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $colsXml
            . "<sheetData>{$rowsXml}</sheetData>"
            . $autoFilterXml
            . $mergeXml
            . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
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
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp &quot;#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="0.0"/>'
            . '</numFmts>'
            . '<fonts count="9">'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF1E293B"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FFCCFBF1"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF0F766E"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFBE123C"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF9F1239"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF134E4A"/></font>'
            . '</fonts>'
            . '<fills count="10">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF115E59"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF0FDFA"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF1F2"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF155E63"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFE4E6"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFCCFBF1"/></patternFill></fill>'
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
            . '<cellXfs count="18">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="5" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="6" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="7" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="7" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="8" fillId="9" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="4" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="8" fillId="9" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $tmpPath = tempnam(sys_get_temp_dir(), 'recap_abs_') . '.xlsx';
        $zip = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rekap Absensi" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $tmpPath;
    }

    /**
     * Display the individual employee attendance detail page.
     * Replicates the layout in reference image 2.
     */
    public function show(Request $request, User $user, DeductionService $deductionService, LeaveService $leaveService): View|\Illuminate\Http\RedirectResponse
    {
        $actor = $request->user();
        if (! $actor || ! $actor->hasRole(['super_admin', 'admin', 'hrd'])) {
            if ($actor && $actor->hasRole('ceo')) {
                return redirect()->route('attendance.employee-recap', [
                    'year' => (int) $request->integer('year', (int) now('Asia/Jakarta')->format('Y')),
                    'month' => (int) $request->integer('month', (int) now('Asia/Jakarta')->format('n')),
                ]);
            }
            abort(403, 'Akses detail absensi karyawan hanya untuk HRD dan Administrator.');
        }

        $now = now('Asia/Jakarta');
        $year = (int) $request->integer('year', (int) $now->format('Y'));
        $month = (int) $request->integer('month', (int) $now->format('n'));

        // Generate report
        $monthlyReport = $deductionService->calculateUserMonthlyReport($user, $year, $month);

        // Fetch attendances keyed by date Y-m-d
        $attendances = Attendance::query()
            ->where('user_id', $user->id)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->with(['shift', 'officeLocation'])
            ->get()
            ->keyBy(function ($item) {
                return Carbon::parse($item->date)->format('Y-m-d');
            });

        // Schedules keyed by date
        $schedules = MonthlySchedule::query()
            ->where('user_id', $user->id)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->with('shift')
            ->get()
            ->keyBy(function ($item) {
                return Carbon::parse($item->date)->format('Y-m-d');
            });

        // Leaves for user
        $leaves = Leave::query()
            ->where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereYear('start_date', $year)
            ->get();

        $monthLeavesCount = $leaves->filter(function ($l) use ($month) {
            return Carbon::parse($l->start_date)->month == $month;
        })->count();

        // Metric stats
        $hadirCount = $attendances->filter(fn ($a) => $a->status === 'present' || ($a->status === 'incomplete' && (int) $a->late_minutes === 0))->count();
        $terlambatCount = $attendances->filter(fn ($a) => $a->status === 'late' || ($a->status === 'incomplete' && (int) $a->late_minutes > 0))->count();
        $alpaCount = (int) ($monthlyReport['total_alpa_days'] ?? 0);
        if ($alpaCount === 0) {
            $alpaCount = $attendances->where('status', 'alpa')->count();
        }

        $balance = $leaveService->getOrCreateBalance($user, $year);
        $sisaCuti = max(0, (int) ($balance->remaining_days ?? 0));
        $annualQuota = (int) ($balance->annual_quota ?? 12);
        $cutiTerpakaiAnnual = (int) $leaves->sum('working_days');

        $totalPotongan = (float) ($monthlyReport['grand_total_deduction'] ?? 0);
        $telatPotongan = (float) ($monthlyReport['total_late_deduction'] ?? 0);
        $alpaPotongan = (float) ($monthlyReport['total_alpa_deduction'] ?? 0);

        // Build Daily Items Table for the month
        $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;
        $dailyRows = [];

        // Daily item deduction mapping from $monthlyReport['daily_items']
        $deductionItemsByDate = [];
        foreach ($monthlyReport['daily_items'] ?? [] as $dItem) {
            if (isset($dItem['date'])) {
                $deductionItemsByDate[$dItem['date']] = $dItem;
            }
        }

        $alpaSequence = 0;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $cDate = Carbon::createFromDate($year, $month, $day, 'Asia/Jakarta');
            $dateStr = $cDate->format('Y-m-d');

            $att = $attendances->get($dateStr);
            $sched = $schedules->get($dateStr);
            $dItem = $deductionItemsByDate[$dateStr] ?? null;

            $isSunday = $cDate->isSunday();
            $dayName = $cDate->translatedFormat('l');
            $dateFormatted = $cDate->translatedFormat('d/m/Y');

            // Determine status and shift
            $shiftLabel = '-';
            if ($sched && $sched->shift) {
                $shiftLabel = $sched->shift->name;
            } elseif ($att && $att->shift) {
                $shiftLabel = $att->shift->name;
            } elseif ($isSunday) {
                $shiftLabel = 'Libur';
            }

            $status = 'Libur';
            $clockIn = '-';
            $clockOut = '-';
            $photoPath = null;
            $photoUrl = null;
            $lateText = null;
            $potonganBadge = null;

            // Check if there is an approved leave on this date
            $matchingLeave = $leaves->first(function ($l) use ($cDate) {
                return $cDate->betweenIncluded(
                    Carbon::parse($l->start_date)->startOfDay(),
                    Carbon::parse($l->end_date)->startOfDay()
                );
            });

            $schedShift = $sched?->shift;
            $isScheduledOff = $schedShift && (
                (bool) ($schedShift->is_day_off ?? false)
                || in_array(strtoupper((string) ($schedShift->code ?? '')), ['L', 'LIBUR', 'OFF'], true)
                || str_contains(strtolower((string) ($schedShift->name ?? '')), 'libur')
            );

            if ($att) {
                $status = $att->status; // present, late, alpa, leave, etc.
                if (strtolower((string) $status) === 'incomplete') {
                    $status = ((int) $att->late_minutes > 0) ? 'late' : 'present';
                }
                if (in_array(strtolower($status), ['leave', 'cuti', 'izin', 'sakit', 'sick', 'special'])) {
                    if ($matchingLeave) {
                        $status = match ($matchingLeave->leave_type) {
                            'sick' => 'sakit',
                            'annual' => 'cuti',
                            default => 'izin',
                        };
                    } elseif (str_contains(strtolower($att->notes ?? ''), 'sick') || str_contains(strtolower($att->notes ?? ''), 'sakit') || in_array(strtolower($status), ['sick', 'sakit'])) {
                        $status = 'sakit';
                    } elseif (str_contains(strtolower($att->notes ?? ''), 'special') || str_contains(strtolower($att->notes ?? ''), 'izin') || in_array(strtolower($status), ['izin', 'special'])) {
                        $status = 'izin';
                    } else {
                        $status = 'cuti';
                    }
                }
                if ($att->clock_in_at) {
                    $clockIn = $att->clock_in_at->timezone('Asia/Jakarta')->format('H:i:s');
                }
                if ($att->clock_out_at) {
                    $clockOut = $att->clock_out_at->timezone('Asia/Jakarta')->format('H:i:s');
                }
                if ($att->late_minutes > 0) {
                    $hours = intdiv($att->late_minutes, 60);
                    $mins = $att->late_minutes % 60;
                    $lateText = $hours > 0 ? "{$hours} jam {$mins} menit" : "{$mins} menit";
                }
                $photoPath = $att->photo_in_primary_path ?: $att->photo_out_path;
                $photoUrl = $photoPath ? route('attendance.photo', $att->id) : null;
            } elseif ($matchingLeave) {
                $status = match ($matchingLeave->leave_type) {
                    'sick' => 'sakit',
                    'annual' => 'cuti',
                    default => 'izin',
                };
            } elseif ($isSunday || $isScheduledOff) {
                $status = 'Libur';
            } elseif ($cDate->isPast() && ! $isSunday) {
                // If it was in the past and no attendance recorded
                if ($dItem && (float) $dItem['alpa_deduction'] > 0) {
                    $status = 'alpa';
                } else {
                    $status = ($sched && ! $isScheduledOff) ? 'alpa' : 'Libur';
                }
            } else {
                $status = '-';
            }

            // Deductions badge
            if ($dItem) {
                $totD = (float) ($dItem['total_deduction'] ?? 0);
                if ($totD > 0) {
                    if ((float) $dItem['alpa_deduction'] > 0) {
                        $alpaSequence++;
                        $potonganBadge = [
                            'amount' => 'Rp ' . number_format((float) $dItem['alpa_deduction'], 0, ',', '.'),
                            'note' => "potongan alpa (alpa ke-{$alpaSequence})",
                            'type' => 'alpa',
                        ];
                    } elseif ((float) $dItem['late_deduction'] > 0) {
                        $potonganBadge = [
                            'amount' => 'Rp ' . number_format((float) $dItem['late_deduction'], 0, ',', '.'),
                            'note' => 'potongan terlambat',
                            'type' => 'late',
                        ];
                    }
                }
            }

            $dailyRows[] = [
                'day_name' => $dayName,
                'date_formatted' => $dateFormatted,
                'date_str' => $dateStr,
                'photo_path' => $photoPath,
                'photo_url' => $photoUrl,
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'late_text' => $lateText,
                'shift_label' => $shiftLabel,
                'status' => $status,
                'potongan_badge' => $potonganBadge,
            ];
        }

        return view('attendance.employee_recap.show', [
            'user' => $user,
            'year' => $year,
            'month' => $month,
            'hadirCount' => $hadirCount,
            'terlambatCount' => $terlambatCount,
            'alpaCount' => $alpaCount,
            'sisaCuti' => $sisaCuti,
            'annualQuota' => $annualQuota,
            'cutiTerpakaiAnnual' => $cutiTerpakaiAnnual,
            'monthLeavesCount' => $monthLeavesCount,
            'totalPotongan' => $totalPotongan,
            'telatPotongan' => $telatPotongan,
            'alpaPotongan' => $alpaPotongan,
            'dailyRows' => $dailyRows,
        ]);
    }
}

