<?php

namespace App\Modules\Attendance\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Leave;
use App\Models\MonthlySchedule;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Attendance\Services\DeductionService;
use App\Modules\Attendance\Services\LeaveService;
use App\Services\SystemSettingService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AttendanceReportController extends Controller
{
    /**
     * Display daily attendance report for admin/hrd.
     */
    public function index(Request $request, LeaveService $leaveService, DeductionService $deductionService): View|\Illuminate\Http\RedirectResponse
    {
        $actor = $request->user();
        if ($actor && $actor->hasRole('ceo')) {
            return redirect()->route('attendance.employee-recap');
        }

        if (! $actor || ! $actor->hasRole(['super_admin', 'admin']) || $actor->hasRole('finance') || strtolower($actor->division ?? '') === 'finance') {
            abort(403, 'Akses laporan absensi hanya untuk Administrator dan Direksi.');
        }

        // Parse filter date (default: today)
        $dateInput = $request->input('date');
        try {
            $carbonDate = $dateInput ? Carbon::parse($dateInput) : now('Asia/Jakarta');
        } catch (Exception $e) {
            $carbonDate = now('Asia/Jakarta');
        }
        $targetDateStr = $carbonDate->toDateString();
        $year = (int) $carbonDate->format('Y');
        $month = (int) $carbonDate->format('n');

        // Query active employees (retrieve all active employees so client-side instant search is smooth and responsive)
        $searchTerm = trim($request->input('q', $request->input('search', '')));
        $employees = User::query()
            ->where('is_active', true)
            ->attendanceActive()
            ->orderBy('name')
            ->get();

        // Get attendances for target date
        $attendances = Attendance::query()
            ->whereDate('date', $targetDateStr)
            ->with(['shift', 'officeLocation'])
            ->get()
            ->keyBy('user_id');

        // Get schedules for target date
        $schedules = MonthlySchedule::query()
            ->whereDate('date', $targetDateStr)
            ->with(['shift', 'officeLocation'])
            ->get()
            ->keyBy('user_id');

        // Approved leaves on target date
        $approvedLeaveUserIds = Leave::query()
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $targetDateStr)
            ->whereDate('end_date', '>=', $targetDateStr)
            ->pluck('user_id')
            ->flip();

        $asOf = $carbonDate->copy()->endOfDay();
        $lateFeePerMinute = SystemSettingService::getFloat('attendance.late_fee_per_minute', 250.0, $asOf);
        $dailyMaxLateFee = SystemSettingService::getFloat('attendance.daily_max_late_fee', 50000.0, $asOf);
        $defaultAlpaFee = SystemSettingService::getFloat('attendance.default_alpa_fee', 25000.0, $asOf);

        // Build composite row for each employee
        $rows = $employees->map(function (User $emp) use ($attendances, $schedules, $approvedLeaveUserIds, $leaveService, $deductionService, $year, $month, $carbonDate, $lateFeePerMinute, $dailyMaxLateFee, $defaultAlpaFee) {
            /** @var Attendance|null $att */
            $att = $attendances->get($emp->id);
            /** @var MonthlySchedule|null $sched */
            $sched = $schedules->get($emp->id);

            // Leave balance
            $balance = $leaveService->getOrCreateBalance($emp, $year);
            $remainingLeave = $balance->remaining_days;

            // Monthly alpa count for employee
            $monthlyAlpas = Attendance::query()
                ->where('user_id', $emp->id)
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->where('status', 'absent')
                ->whereDate('date', '<=', $carbonDate->toDateString())
                ->count();

            // Status determination
            $status = $att ? $att->status : 'absent';
            $isAlpa = ($status === 'absent');

            // Format clock in / out
            $clockInStr = $att?->clock_in_at ? $att->clock_in_at->format('H:i:s') : null;
            $clockOutStr = $att?->clock_out_at ? $att->clock_out_at->format('H:i:s') : null;

            // Duration
            $workDuration = null;
            if ($att?->work_duration_minutes) {
                $h = floor($att->work_duration_minutes / 60);
                $m = $att->work_duration_minutes % 60;
                $workDuration = $h > 0 ? "{$h} jam {$m} m" : "{$m} menit";
            } elseif ($att?->clock_in_at && $att?->clock_out_at) {
                $diff = (int) abs($att->clock_in_at->diffInMinutes($att->clock_out_at));
                $h = floor($diff / 60);
                $m = $diff % 60;
                $workDuration = $h > 0 ? "{$h} jam {$m} m" : "{$m} menit";
            }

            // Distance & Location
            $distanceStr = null;
            if ($att && $att->distance_m_in !== null) {
                if ($att->distance_m_in >= 1000) {
                    $distanceStr = number_format($att->distance_m_in / 1000, 1, '.', '') . ' km';
                } else {
                    $distanceStr = round($att->distance_m_in) . ' m';
                }
            }

            $mapUrl = null;
            if ($att && $att->lat_in && $att->lng_in) {
                $mapUrl = "https://www.google.com/maps?q={$att->lat_in},{$att->lng_in}";
            }

            // Photo path & URL
            $photoPath = $att?->photo_in_primary_path ?: $att?->photo_out_path;
            $photoUrl = ($att && $photoPath) ? route('attendance.photo', $att->id) : null;

            // Alpa deduction label (e.g. Cuti (1/3 Alpa))
            $alpaCutiLabel = null;
            if ($isAlpa) {
                $alpaIndex = max(1, $monthlyAlpas);
                if ($alpaIndex <= 3 && $remainingLeave > 0) {
                    $alpaCutiLabel = "Cuti ({$alpaIndex}/3 Alpa)";
                } else {
                    $alpaCutiLabel = "Potong Gaji";
                }
            }

            $lateMinutes = (int) ($att?->late_minutes ?? 0);
            $hasApprovedLeave = $approvedLeaveUserIds->has($emp->id);
            $resolvedDeduction = $deductionService->resolveDeductionAmounts(
                attendance: $att,
                user: $emp,
                hasApprovedLeave: $hasApprovedLeave,
                lateFeePerMinute: $lateFeePerMinute,
                dailyMaxLateFee: $dailyMaxLateFee,
                defaultAlpaFee: $defaultAlpaFee
            );

            $autoDeductionAmount = 0.0;
            if ($att && $status === 'late' && $att->attendance_type !== 'remote' && $lateMinutes > 0) {
                $autoDeductionAmount = min($dailyMaxLateFee, round($lateMinutes * $lateFeePerMinute, 0));
            } elseif ($isAlpa && ! $hasApprovedLeave) {
                $autoDeductionAmount = $emp->potongan_alpa !== null ? round((float) $emp->potongan_alpa, 0) : round($defaultAlpaFee, 0);
            }

            return [
                'user' => $emp,
                'attendance' => $att,
                'schedule' => $sched,
                'status' => $status,
                'clock_in' => $clockInStr,
                'clock_out' => $clockOutStr,
                'duration' => $workDuration,
                'late_minutes' => $lateMinutes,
                'late_deduction' => round($resolvedDeduction['late_deduction'], 0),
                'alpa_deduction' => round($resolvedDeduction['alpa_deduction'], 0),
                'deduction_amount' => round($resolvedDeduction['total_deduction'], 0),
                'auto_deduction_amount' => $autoDeductionAmount,
                'is_manual_deduction' => $resolvedDeduction['is_manual'],
                'photo_path' => $photoPath,
                'photo_url' => $photoUrl,
                'distance' => $distanceStr,
                'map_url' => $mapUrl,
                'remaining_leave' => $remainingLeave,
                'alpa_cuti_label' => $alpaCutiLabel,
                'notes' => $att?->notes ?? ($isAlpa ? 'Tidak melakukan absensi' : '-'),
            ];
        });

        return view('attendance.reports.index', [
            'targetDate' => $targetDateStr,
            'carbonDate' => $carbonDate,
            'dateFormatted' => $carbonDate->translatedFormat('l, d F Y'),
            'rows' => $rows,
            'totalRecords' => $rows->count(),
            'searchTerm' => $searchTerm,
            'lateFeePerMinute' => $lateFeePerMinute,
            'dailyMaxLateFee' => $dailyMaxLateFee,
        ]);
    }

    /**
     * Update or create attendance record from admin report modal.
     */
    public function updateRecord(Request $request, LeaveService $leaveService): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        if (! $actor || ! $actor->hasRole(['super_admin', 'admin']) || $actor->hasRole('finance') || strtolower($actor->division ?? '') === 'finance') {
            abort(403, 'Akses perubahan data absensi hanya untuk Administrator.');
        }

        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'date' => ['required', 'date'],
            'status' => ['required', 'string', 'in:present,late,leave,sick,special,absent'],
            'clock_in' => ['nullable', 'string'],
            'clock_out' => ['nullable', 'string'],
            'deduction_mode' => ['nullable', 'string', 'in:auto,manual'],
            'deduction_amount' => ['nullable', 'numeric', 'min:0', 'max:50000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $userId = (int) $request->input('user_id');
        $dateStr = Carbon::parse($request->input('date'))->toDateString();
        $status = $request->input('status');
        $notes = $request->input('notes');

        $attendance = Attendance::query()
            ->where('user_id', $userId)
            ->whereDate('date', $dateStr)
            ->first() ?? new Attendance([
                'user_id' => $userId,
                'date' => $dateStr,
            ]);

        $attendance->status = $status;
        $attendance->notes = $notes;
        $attendance->source = 'admin_override';
        $attendance->reviewed_by = $actor->id;
        $attendance->reviewed_at = now();
        $attendance->review_notes = 'Disesuaikan oleh Admin ' . $actor->name;

        // Parse Clock In
        if ($request->filled('clock_in')) {
            $rawIn = trim($request->input('clock_in'));
            $attendance->clock_in_at = Carbon::parse("{$dateStr} {$rawIn}", 'Asia/Jakarta');
        } elseif ($status === 'absent') {
            $attendance->clock_in_at = null;
        }

        // Parse Clock Out
        if ($request->filled('clock_out')) {
            $rawOut = trim($request->input('clock_out'));
            $attendance->clock_out_at = Carbon::parse("{$dateStr} {$rawOut}", 'Asia/Jakarta');
        } elseif ($status === 'absent') {
            $attendance->clock_out_at = null;
        }

        // Recalculate late_minutes when clock_in or status changes
        if ($status === 'late' && $attendance->clock_in_at) {
            $computedLate = $this->computeLateMinutesForDate(
                $userId,
                $dateStr,
                $attendance->clock_in_at,
                (string) ($attendance->attendance_type ?? 'office')
            );
            if ($computedLate > 0) {
                $attendance->late_minutes = $computedLate;
            }
        } elseif ($status !== 'late') {
            $attendance->late_minutes = 0;
        }

        // Handle manual deduction override (null = auto calculate from rules)
        $deductionMode = (string) $request->input('deduction_mode', 'auto');
        if ($deductionMode === 'manual' && $request->filled('deduction_amount')) {
            $attendance->manual_deduction = max(0.0, round((float) $request->input('deduction_amount'), 2));
        } else {
            $attendance->manual_deduction = null;
        }

        // Calculate work duration if both clock in and clock out exist
        if ($attendance->clock_in_at && $attendance->clock_out_at) {
            $attendance->work_duration_minutes = (int) max(0, $attendance->clock_in_at->diffInMinutes($attendance->clock_out_at, false));
        } elseif ($status === 'absent') {
            $attendance->work_duration_minutes = 0;
        }

        $attendance->save();

        // Sync alpa if relevant
        $leaveService->syncDailyAlpa($dateStr);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Data absensi karyawan berhasil diperbarui.',
            ]);
        }

        $searchTerm = trim($request->input('q', $request->input('search', '')));
        $redirectParams = ['date' => $dateStr];
        if ($searchTerm !== '') {
            $redirectParams['q'] = $searchTerm;
        }

        return redirect()->route('attendance.reports', $redirectParams)
            ->with('success', 'Data absensi karyawan berhasil diperbarui.');
    }

    /**
     * Quick status update via dropdown.
     */
    public function quickStatus(Request $request, LeaveService $leaveService): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        if (! $actor || ! $actor->hasRole(['super_admin', 'admin']) || $actor->hasRole('finance') || strtolower($actor->division ?? '') === 'finance') {
            abort(403, 'Akses perubahan status absensi hanya untuk Administrator.');
        }

        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'date' => ['required', 'date'],
            'status' => ['required', 'string', 'in:present,late,leave,sick,special,absent'],
        ]);

        $userId = (int) $request->input('user_id');
        $dateStr = Carbon::parse($request->input('date'))->toDateString();
        $status = $request->input('status');

        $attendance = Attendance::query()
            ->where('user_id', $userId)
            ->whereDate('date', $dateStr)
            ->first() ?? new Attendance([
                'user_id' => $userId,
                'date' => $dateStr,
            ]);

        $attendance->status = $status;
        $attendance->source = 'admin_quick_status';
        $attendance->reviewed_by = $actor->id;
        $attendance->reviewed_at = now();
        $attendance->manual_deduction = null;

        if ($status === 'present') {
            if (! $attendance->clock_in_at) {
                $attendance->clock_in_at = Carbon::parse("{$dateStr} 08:00:00", 'Asia/Jakarta');
            }
            $attendance->late_minutes = 0;
        } elseif ($status === 'late') {
            if ($attendance->clock_in_at) {
                $computedLate = $this->computeLateMinutesForDate(
                    $userId,
                    $dateStr,
                    $attendance->clock_in_at,
                    (string) ($attendance->attendance_type ?? 'office')
                );
                if ($computedLate > 0) {
                    $attendance->late_minutes = $computedLate;
                }
            }
        } elseif ($status === 'absent') {
            $attendance->clock_in_at = null;
            $attendance->clock_out_at = null;
            $attendance->late_minutes = 0;
            $attendance->work_duration_minutes = 0;
        } else {
            $attendance->late_minutes = 0;
        }

        $attendance->save();
        $leaveService->syncDailyAlpa($dateStr);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Status berhasil diubah menjadi {$status}.",
            ]);
        }

        $searchTerm = trim($request->input('q', $request->input('search', '')));
        $redirectParams = ['date' => $dateStr];
        if ($searchTerm !== '') {
            $redirectParams['q'] = $searchTerm;
        }

        return redirect()->route('attendance.reports', $redirectParams)
            ->with('success', "Status absensi berhasil diubah menjadi {$status}.");
    }

    /**
     * Export daily attendance report to styled native Excel (.xlsx).
     */
    public function exportCsv(Request $request, LeaveService $leaveService, DeductionService $deductionService): Response
    {
        $actor = $request->user();
        if (! $actor || ! $actor->hasRole(['super_admin', 'admin', 'ceo']) || $actor->hasRole('finance') || strtolower($actor->division ?? '') === 'finance') {
            abort(403, 'Akses laporan absensi hanya untuk Administrator dan Direksi.');
        }

        $dateInput = $request->input('date', now('Asia/Jakarta')->toDateString());
        $carbonDate = Carbon::parse($dateInput);
        $dateStr = $carbonDate->toDateString();
        $dateLabel = $carbonDate->locale('id')->translatedFormat('d F Y');
        $year = (int) $carbonDate->format('Y');

        $employees = User::query()->where('is_active', true)->attendanceActive()->orderBy('name')->get();
        $attendances = Attendance::query()->whereDate('date', $dateStr)->get()->keyBy('user_id');
        $approvedLeaveUserIds = Leave::query()
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->pluck('user_id')
            ->flip();

        $asOf = $carbonDate->copy()->endOfDay();
        $lateFeePerMinute = SystemSettingService::getFloat('attendance.late_fee_per_minute', 250.0, $asOf);
        $dailyMaxLateFee = SystemSettingService::getFloat('attendance.daily_max_late_fee', 50000.0, $asOf);
        $defaultAlpaFee = SystemSettingService::getFloat('attendance.default_alpa_fee', 25000.0, $asOf);

        $rows = [];
        $presentCount = 0;
        $lateCount = 0;
        $absentCount = 0;
        $totalDeductionAll = 0;

        foreach ($employees as $emp) {
            /** @var Attendance|null $att */
            $att = $attendances->get($emp->id);
            $rawStatus = strtolower((string) ($att ? $att->status : 'absent'));
            $balance = $leaveService->getOrCreateBalance($emp, $year);
            $resolved = $deductionService->resolveDeductionAmounts(
                attendance: $att,
                user: $emp,
                hasApprovedLeave: $approvedLeaveUserIds->has($emp->id),
                lateFeePerMinute: $lateFeePerMinute,
                dailyMaxLateFee: $dailyMaxLateFee,
                defaultAlpaFee: $defaultAlpaFee
            );

            $deductionVal = (int) round($resolved['total_deduction']);
            $totalDeductionAll += $deductionVal;

            if (in_array($rawStatus, ['late', 'terlambat'], true)) {
                $lateCount++;
                $presentCount++;
            } elseif (in_array($rawStatus, ['present', 'hadir', 'on_time', 'remote', 'wfh'], true)) {
                $presentCount++;
            } elseif (in_array($rawStatus, ['absent', 'alpa', 'alpha'], true)) {
                $absentCount++;
            }

            $rows[] = [
                'emp' => $emp,
                'att' => $att,
                'status' => $rawStatus,
                'deduction' => $deductionVal,
                'remaining_days' => (int) $balance->remaining_days,
                'notes' => trim((string) ($att?->notes ?? ($rawStatus === 'absent' ? 'Tidak melakukan absensi' : '-'))) ?: '-',
            ];
        }

        $totalEmployees = count($rows);
        $printedAt = Carbon::now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';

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
        $colCount = 14; // A..N

        // Row 1: Corporate Title Banner (A1:N1)
        $r1 = '';
        for ($c = 0; $c < $colCount; $c++) {
            $ref = $colLetters($c) . '1';
            $r1 .= $c === 0
                ? $strCell($ref, 'LAPORAN ABSENSI HARIAN KARYAWAN — PT. MSN', 1)
                : "<c r=\"{$ref}\" s=\"1\"/>";
        }
        $rowsXml .= "<row r=\"1\" ht=\"30\" customHeight=\"1\">{$r1}</row>";

        // Row 2: Subtitle Banner (A2:N2)
        $r2 = '';
        $subtitle = "Tanggal: {$dateLabel}   |   Total Karyawan: {$totalEmployees}   |   Dicetak: {$printedAt}";
        for ($c = 0; $c < $colCount; $c++) {
            $ref = $colLetters($c) . '2';
            $r2 .= $c === 0
                ? $strCell($ref, $subtitle, 2)
                : "<c r=\"{$ref}\" s=\"2\"/>";
        }
        $rowsXml .= "<row r=\"2\" ht=\"21\" customHeight=\"1\">{$r2}</row>";

        // Row 3: Spacer
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';

        // Row 4: KPI Summary Strip (A4:N4)
        $r4 = $strCell('A4', 'Total Karyawan:', 3)
            . $strCell('B4', '', 3)
            . $numCell('C4', $totalEmployees, 4)
            . $strCell('D4', 'Hadir:', 3)
            . $numCell('E4', $presentCount, 4)
            . $strCell('F4', 'Terlambat:', 3)
            . $numCell('G4', $lateCount, 4)
            . $strCell('H4', 'Alpa / Tidak Absen:', 3)
            . $strCell('I4', '', 3)
            . $numCell('J4', $absentCount, 4)
            . $strCell('K4', 'Total Potongan:', 3)
            . $strCell('L4', '', 3)
            . $numCell('M4', $totalDeductionAll, 5)
            . $strCell('N4', '', 5);
        $rowsXml .= "<row r=\"4\" ht=\"23\" customHeight=\"1\">{$r4}</row>";

        // Row 5: Spacer
        $rowsXml .= '<row r="5" ht="10" customHeight="1"/>';

        // Row 6: Table Column Headers
        $headers = [
            'No',
            'NIK / Kode',
            'Nama Karyawan',
            'Divisi',
            'Tanggal',
            'Jam Masuk',
            'Jam Pulang',
            'Durasi Kerja',
            'Status',
            'Terlambat (Menit)',
            'Potongan (Rp)',
            'Jarak (m)',
            'Sisa Cuti (Hari)',
            'Keterangan',
        ];
        $r6 = '';
        foreach ($headers as $cIdx => $hText) {
            $r6 .= $strCell($colLetters($cIdx) . '6', $hText, 6);
        }
        $rowsXml .= "<row r=\"6\" ht=\"26\" customHeight=\"1\">{$r6}</row>";

        // Data Rows starting at Row 7
        $startRow = 7;
        $currentRow = $startRow;

        foreach ($rows as $idx => $r) {
            /** @var User $emp */
            $emp = $r['emp'];
            /** @var Attendance|null $att */
            $att = $r['att'];
            $isAlt = ($idx % 2 === 1);
            $sCenter = $isAlt ? 8 : 7;
            $sLeft = $isAlt ? 10 : 9;
            $sCurrency = $isAlt ? 12 : 11;
            $sWrapLeft = $isAlt ? 20 : 19;

            [$statusLabel, $statusStyle] = match ($r['status']) {
                'present', 'hadir', 'on_time' => ['HADIR', 16],
                'late', 'terlambat' => ['TERLAMBAT', 18],
                'remote', 'wfh' => ['REMOTE / WFH', 17],
                'leave', 'cuti', 'izin', 'sick', 'sakit' => [strtoupper($r['status']), 17],
                'absent', 'alpa', 'alpha' => ['ALPA', 13],
                default => [strtoupper($r['status']), $sCenter],
            };

            $deductionStyle = $r['deduction'] > 0 ? 14 : $sCurrency;
            $distStr = ($att && $att->distance_m_in !== null) ? (string) $att->distance_m_in : '-';
            $notesText = $r['notes'];
            $rowHeight = max(22, min(58, 16 + (int) ceil(mb_strlen($notesText) / 34) * 12));

            $rowCells = ''
                . $numCell("A{$currentRow}", $idx + 1, $sCenter)
                . $strCell("B{$currentRow}", (string) ($emp->employee_code ?: ('KR' . $emp->id)), $sCenter)
                . $strCell("C{$currentRow}", strtoupper((string) $emp->name), $sLeft)
                . $strCell("D{$currentRow}", (string) ($emp->division ?? '-'), $sLeft)
                . $strCell("E{$currentRow}", $carbonDate->format('d/m/Y'), $sCenter)
                . $strCell("F{$currentRow}", $att?->clock_in_at ? $att->clock_in_at->format('H:i:s') : '-', $sCenter)
                . $strCell("G{$currentRow}", $att?->clock_out_at ? $att->clock_out_at->format('H:i:s') : '-', $sCenter)
                . $strCell("H{$currentRow}", $att?->work_duration_minutes ? round($att->work_duration_minutes / 60, 1) . ' jam' : '-', $sCenter)
                . $strCell("I{$currentRow}", $statusLabel, $statusStyle)
                . $numCell("J{$currentRow}", (int) ($att?->late_minutes ?? 0), $sCenter)
                . $numCell("K{$currentRow}", $r['deduction'], $deductionStyle)
                . $strCell("L{$currentRow}", $distStr, $sCenter)
                . $numCell("M{$currentRow}", $r['remaining_days'], $sCenter)
                . $strCell("N{$currentRow}", $notesText, $sWrapLeft);

            $rowsXml .= "<row r=\"{$currentRow}\" ht=\"{$rowHeight}\" customHeight=\"1\">{$rowCells}</row>";
            $currentRow++;
        }

        $lastDataRow = max($startRow, $currentRow - 1);
        $totalRow = $currentRow;

        // Totals Footer Row with SUM formulas
        if ($totalEmployees > 0) {
            $rTot = ''
                . $strCell("A{$totalRow}", 'TOTAL KESELURUHAN', 15)
                . "<c r=\"B{$totalRow}\" s=\"15\"/>"
                . "<c r=\"C{$totalRow}\" s=\"15\"/>"
                . "<c r=\"D{$totalRow}\" s=\"15\"/>"
                . "<c r=\"E{$totalRow}\" s=\"15\"/>"
                . "<c r=\"F{$totalRow}\" s=\"15\"/>"
                . "<c r=\"G{$totalRow}\" s=\"15\"/>"
                . "<c r=\"H{$totalRow}\" s=\"15\"/>"
                . "<c r=\"I{$totalRow}\" s=\"15\"/>"
                . $formulaCell("J{$totalRow}", "SUM(J{$startRow}:J{$lastDataRow})", 15)
                . $formulaCell("K{$totalRow}", "SUM(K{$startRow}:K{$lastDataRow})", 21)
                . "<c r=\"L{$totalRow}\" s=\"15\"/>"
                . "<c r=\"M{$totalRow}\" s=\"15\"/>"
                . "<c r=\"N{$totalRow}\" s=\"15\"/>";
            $rowsXml .= "<row r=\"{$totalRow}\" ht=\"25\" customHeight=\"1\">{$rTot}</row>";
        }

        $colsXml = '<cols>'
            . '<col min="1" max="1" width="5" customWidth="1"/>'
            . '<col min="2" max="2" width="12" customWidth="1"/>'
            . '<col min="3" max="3" width="26" customWidth="1"/>'
            . '<col min="4" max="4" width="16" customWidth="1"/>'
            . '<col min="5" max="5" width="12" customWidth="1"/>'
            . '<col min="6" max="6" width="12" customWidth="1"/>'
            . '<col min="7" max="7" width="12" customWidth="1"/>'
            . '<col min="8" max="8" width="13" customWidth="1"/>'
            . '<col min="9" max="9" width="15" customWidth="1"/>'
            . '<col min="10" max="10" width="15" customWidth="1"/>'
            . '<col min="11" max="11" width="18" customWidth="1"/>'
            . '<col min="12" max="12" width="11" customWidth="1"/>'
            . '<col min="13" max="13" width="14" customWidth="1"/>'
            . '<col min="14" max="14" width="34" customWidth="1"/>'
            . '</cols>';

        $merges = [
            'A1:N1',
            'A2:N2',
            'A4:B4',
            'H4:I4',
            'K4:L4',
            'M4:N4',
        ];
        if ($totalEmployees > 0) {
            $merges[] = "A{$totalRow}:I{$totalRow}";
        }
        $mergeXml = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $m) {
            $mergeXml .= "<mergeCell ref=\"{$m}\"/>";
        }
        $mergeXml .= '</mergeCells>';

        $autoFilterXml = $totalEmployees > 0 ? "<autoFilter ref=\"A6:N{$lastDataRow}\"/>" : '';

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
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp &quot;#,##0"/>'
            . '</numFmts>'
            . '<fonts count="12">'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF1E293B"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FFCCFBF1"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF0F766E"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFBE123C"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF9F1239"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF134E4A"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF065F46"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF075985"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF92400E"/></font>'
            . '</fonts>'
            . '<fills count="12">'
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
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE0F2FE"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>'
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
            . '<cellXfs count="22">'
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
            . '<xf numFmtId="0" fontId="9" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="10" fillId="10" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="11" fillId="11" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="8" fillId="9" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $tmpPath = tempnam(sys_get_temp_dir(), 'abs_harian_') . '.xlsx';
        $zip = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan Absensi" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $fileName = "Laporan_Absensi_Harian_{$dateStr}.xlsx";

        return response()->download($tmpPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Compute late minutes against the user's scheduled shift (or default Shift P) on a date.
     */
    private function computeLateMinutesForDate(int $userId, string $dateStr, Carbon $clockInAt, string $attendanceType = 'office'): int
    {
        if ($attendanceType === 'remote') {
            return 0;
        }

        $schedule = MonthlySchedule::query()
            ->with('shift')
            ->where('user_id', $userId)
            ->whereDate('date', $dateStr)
            ->first();

        $shift = $schedule?->shift ?: Shift::query()->where('code', 'P')->first();
        if (! $shift || $shift->is_day_off) {
            return 0;
        }

        $startTimeStr = ($schedule && ! empty($schedule->custom_start_time))
            ? (string) $schedule->custom_start_time
            : (string) ($shift->start_time ?? '');

        if ($startTimeStr === '') {
            return 0;
        }

        $shiftStart = Carbon::parse("{$dateStr} {$startTimeStr}", 'Asia/Jakarta');
        $toleranceDeadline = $shiftStart->copy()->addMinutes((int) ($shift->late_tolerance_minutes ?? 15));
        $clockInJakarta = $clockInAt->copy()->timezone('Asia/Jakarta');

        if ($clockInJakarta->lessThanOrEqualTo($toleranceDeadline)) {
            return 0;
        }

        return (int) $shiftStart->diffInMinutes($clockInJakarta);
    }

    /**
     * Serve attendance selfie photo securely.
     */
    public function photo(Request $request, Attendance $attendance)
    {
        $actor = $request->user();
        if (! $actor) {
            abort(401);
        }

        $canView = $actor->id === $attendance->user_id
            || $actor->hasRole(['super_admin', 'admin', 'hrd', 'atasan', 'ceo'])
            || $actor->can('attendance.reports');

        abort_unless($canView, 403, 'Akses ditolak.');

        $path = $attendance->photo_in_primary_path ?: $attendance->photo_out_path ?: $attendance->photo_in_challenge_path;

        $placeholderSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300" viewBox="0 0 300 300"><rect width="100%" height="100%" fill="#f1f5f9"/><circle cx="150" cy="115" r="45" fill="#cbd5e1"/><path d="M70 230c0-44.2 35.8-80 80-80s80 35.8 80 80v20H70v-20z" fill="#cbd5e1"/><text x="50%" y="275" font-family="sans-serif" font-size="12" font-weight="bold" fill="#64748b" text-anchor="middle">Foto Tidak Ditemukan</text></svg>';

        if (! $path) {
            return response($placeholderSvg, 200, ['Content-Type' => 'image/svg+xml']);
        }

        $content = null;
        if (Storage::disk('private')->exists($path)) {
            $content = Storage::disk('private')->get($path);
        } elseif (Storage::disk('public')->exists($path)) {
            $content = Storage::disk('public')->get($path);
        } elseif (Storage::exists($path)) {
            $content = Storage::get($path);
        }

        if (! $content || $content === 'MANUAL') {
            return response($placeholderSvg, 200, ['Content-Type' => 'image/svg+xml']);
        }

        // If content is Data URL (data:image/jpeg;base64,...)
        if (preg_match('/^data:image\/(\w+);base64,(.+)$/s', $content, $matches)) {
            $mime = 'image/' . $matches[1];
            $binary = base64_decode($matches[2]);
            return response($binary, 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        // If raw base64 string
        $decoded = base64_decode($content, true);
        if ($decoded !== false && (str_starts_with($decoded, "\xFF\xD8\xFF") || str_starts_with($decoded, "\x89PNG"))) {
            $mime = str_starts_with($decoded, "\xFF\xD8\xFF") ? 'image/jpeg' : 'image/png';
            return response($decoded, 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        // If already binary image bytes
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($content) ?: 'image/jpeg';
        return response($content, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}

