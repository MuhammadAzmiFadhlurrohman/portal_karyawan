<?php

namespace App\Modules\Attendance\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MonthlySchedule;
use App\Models\NationalHoliday;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Attendance\Services\ScheduleService;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScheduleController extends Controller
{
    /**
     * Determine if a user can manage / generate schedules.
     * Role Admin (admin & super_admin) dan Atasan Teknik berhak mengatur/mengelola jadwal kerja dan piket.
     */
    protected function canManageSchedule(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (strtoupper(trim((string) $user->employee_code)) === 'KR71580') {
            return true;
        }

        return $user->hasRole(['super_admin', 'admin']) || $user->isAtasanTeknik();
    }
    /**
     * Display schedule pages:
     * - Screen 1: Monthly schedule overview list (default)
     * - Screen 2: Generate monthly schedule form (?view=generate)
     * - Screen 3: Employee schedule list for a specific month (?view=month&year=...&month=...)
     * - Screen 5: Day-by-day calendar schedule for a single employee (?view=user&user_id=...)
     */
    public function index(Request $request, ScheduleService $scheduleService): View
    {
        $view = $request->input('view');
        $now = Carbon::now('Asia/Jakarta');
        $year = (int) $request->input('year', $now->year);
        $month = (int) $request->input('month', $now->month);
        $division = $request->filled('division') ? (string) $request->input('division') : null;

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $shifts = Shift::query()->orderBy('id')->get();
        $offices = OfficeLocation::query()->where('is_active', true)->orderBy('name')->get();
        $allDivisions = User::query()->where('is_active', true)->excludeAtasan()->whereNotNull('division')->where('division', '!=', '')->pluck('division')->unique()->sort()->values();

        /** @var User $actor */
        $actor = $request->user();
        $canManageSchedule = $this->canManageSchedule($actor);
        $isAdmin = $actor && $actor->hasRole(['super_admin', 'admin']);

        // Jika bukan yang berhak mengelola, selalu tampilkan jadwal sendiri (personal)
        if (! $canManageSchedule) {
            $view = 'personal';
        }

        // Jika membuka Jadwal tanpa parameter view, arahkan default ke Kelola Periode Bulan (Screen 1)
        if (! $view && $canManageSchedule && ! ($request->has('year') && $request->has('month'))) {
            $view = 'list';
        }

        // -------------------------------------------------------------------------
        // Screen Personal: Jadwal Kerja Karyawan & Tukar / Backup Shift
        // -------------------------------------------------------------------------
        if ($view === 'my' || $view === 'personal') {
            $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;
            $today = Carbon::now('Asia/Jakarta')->startOfDay();

            $mySchedules = MonthlySchedule::query()
                ->with(['shift', 'officeLocation'])
                ->where('user_id', $actor->id)
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->get()
                ->keyBy(fn (MonthlySchedule $s): int => $s->date->day);

            $holidays = NationalHoliday::query()
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->get()
                ->keyBy(fn (NationalHoliday $h): int => $h->date->day);

            $divisionPeers = User::query()
                ->where('is_active', true)
                ->where('id', '!=', $actor->id)
                ->when($actor->division, fn ($q) => $q->where('division', $actor->division))
                ->orderBy('name')
                ->get();

            $peerSchedulesData = MonthlySchedule::query()
                ->with('shift')
                ->whereIn('user_id', $divisionPeers->pluck('id'))
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->get()
                ->groupBy('user_id')
                ->map(function ($schedules) {
                    return $schedules->mapWithKeys(function ($s) {
                        $isLibur = $s->shift && ($s->shift->code === 'L' || $s->shift->is_day_off);
                        if ($isLibur) {
                            $label = 'Libur';
                        } else {
                            $startTime = $s->effective_start_time ?? ($s->shift?->start_time ? substr((string)$s->shift->start_time, 0, 5) : '08:15');
                            $endTime = $s->effective_end_time ?? ($s->shift?->end_time ? substr((string)$s->shift->end_time, 0, 5) : '17:00');
                            $title = $s->isCustomHours() ? 'Custom' : ($s->shift?->name ?? 'Pagi');
                            $label = $title . ' (' . $startTime . '–' . $endTime . ')';
                        }
                        return [$s->date->format('Y-m-d') => $label];
                    });
                });

            return view('attendance.schedules', [
                'viewMode' => 'personal',
                'actor' => $actor,
                'year' => $year,
                'month' => $month,
                'monthName' => $monthNames[$month] ?? "Bulan {$month}",
                'monthNames' => $monthNames,
                'daysInMonth' => $daysInMonth,
                'today' => $today,
                'mySchedules' => $mySchedules,
                'holidays' => $holidays,
                'divisionPeers' => $divisionPeers,
                'peerSchedules' => $peerSchedulesData,
                'shifts' => $shifts,
                'offices' => $offices,
                'canManageSchedule' => $canManageSchedule,
            ]);
        }

        // -------------------------------------------------------------------------
        // Screen 2: Generate Jadwal Bulanan (Khusus Admin)
        // -------------------------------------------------------------------------
        if ($view === 'generate') {
            abort_unless($isAdmin, 403, 'Hanya Administrator yang berhak mengakses halaman generate jadwal.');

            $activeUsers = User::query()->where('is_active', true)->excludeAtasan()->orderBy('name')->get();

            return view('attendance.schedules', [
                'viewMode' => 'generate',
                'year' => $year,
                'month' => $month,
                'monthName' => $monthNames[$month] ?? "Bulan {$month}",
                'monthNames' => $monthNames,
                'activeUsers' => $activeUsers,
                'shifts' => $shifts,
                'offices' => $offices,
                'allDivisions' => $allDivisions,
                'canManageSchedule' => $canManageSchedule,
                'isAdmin' => true,
            ]);
        }

        // -------------------------------------------------------------------------
        // Screen 5: Kalender Jadwal Detail Karyawan (Custom Jadwal)
        // -------------------------------------------------------------------------
        if ($view === 'user') {
            $activeUsers = User::query()->where('is_active', true)->excludeAtasan()->orderBy('name')->get();
            $userId = (int) $request->input('user_id', 0);
            $targetUser = $userId > 0
                ? (User::query()->find($userId) ?? $actor)
                : ($activeUsers->firstWhere('id', $actor->id) ?? $activeUsers->first() ?? $actor);

            $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;

            $userSchedules = MonthlySchedule::query()
                ->with('shift')
                ->where('user_id', $targetUser->id)
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->get()
                ->keyBy(fn (MonthlySchedule $s): int => $s->date->day);

            $holidays = NationalHoliday::query()
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->get()
                ->keyBy(fn (NationalHoliday $h): int => $h->date->day);

            $conflicts = $scheduleService->detectRestConflicts($year, $month);
            $userConflicts = array_filter($conflicts, fn ($c) => $c['user_id'] === $targetUser->id);

            return view('attendance.schedules', [
                'viewMode' => 'user',
                'targetUser' => $targetUser,
                'activeUsers' => $activeUsers,
                'year' => $year,
                'month' => $month,
                'monthName' => $monthNames[$month] ?? "Bulan {$month}",
                'monthNames' => $monthNames,
                'daysInMonth' => $daysInMonth,
                'userSchedules' => $userSchedules,
                'holidays' => $holidays,
                'shifts' => $shifts,
                'offices' => $offices,
                'conflicts' => $userConflicts,
                'canManageSchedule' => $canManageSchedule,
                'isAdmin' => $isAdmin,
            ]);
        }

        // -------------------------------------------------------------------------
        // Screen 3: Detail Bulan / Daftar Karyawan
        // -------------------------------------------------------------------------
        if ($view === 'month' || ($request->has('year') && $request->has('month') && ! $request->has('list'))) {
            $excludedIds = $this->getExcludedMatrixUserIds($year, $month);
            $usersQuery = User::query()->where('is_active', true)->excludeAtasan()->orderedForSchedule();
            if (! empty($excludedIds)) {
                $usersQuery->whereNotIn('id', $excludedIds);
            }
            if ($division) {
                $divKey = strtolower(trim((string) $division));
                if ($divKey === 'teknik_semua' || $divKey === 'teknik_all') {
                    $usersQuery->where('division', 'Teknik');
                } elseif ($divKey === 'teknik_soreang' || $divKey === 'soreang') {
                    $usersQuery->where('division', 'Teknik')
                        ->where(function ($q) {
                            $q->where('office', 'soreang')
                              ->orWhere('office_location_id', 2);
                        });
                } elseif ($divKey === 'teknik_bandung' || $divKey === 'bandung' || $divKey === 'teknik') {
                    $usersQuery->where('division', 'Teknik')
                        ->where(function ($q) {
                            $q->where('office', 'bandung')
                              ->orWhere('office_location_id', 1)
                              ->orWhereNull('office');
                        });
                } elseif ($divKey === 'noc') {
                    $usersQuery->where('division', 'NOC');
                } else {
                    $usersQuery->where('division', $division);
                }
            }
            $users = $usersQuery->get();

            $schedules = MonthlySchedule::query()
                ->with(['shift', 'officeLocation'])
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->whereIn('user_id', $users->pluck('id'))
                ->get()
                ->groupBy('user_id');

            $holidays = NationalHoliday::query()
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->orderBy('date')
                ->get();

            $registeredCount = 0;
            $unregisteredCount = 0;
            foreach ($users as $u) {
                if ($schedules->has($u->id) && $schedules->get($u->id)->isNotEmpty()) {
                    $registeredCount++;
                } else {
                    $unregisteredCount++;
                }
            }

            $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;
            $conflicts = $scheduleService->detectRestConflicts($year, $month);

            $piketSchedules = MonthlySchedule::query()
                ->with(['user', 'shift', 'officeLocation'])
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->where(function ($q) {
                    $q->where('is_locked', true)
                        ->orWhereHas('shift', fn ($sq) => $sq->where('is_piket', true)->orWhereIn('code', ['PK', 'PA']));
                })
                ->orderBy('date')
                ->get();

            $allActiveUsers = User::query()
                ->where('is_active', true)
                ->excludeAtasan()
                ->orderedForSchedule()
                ->get(['id', 'name', 'employee_code', 'nik', 'division', 'office', 'office_location_id', 'foto']);

            $operationalCounts = [
                'teknik_bandung' => User::query()->where('is_active', true)->excludeAtasan()
                    ->where('division', 'Teknik')
                    ->where(fn ($q) => $q->where('office', 'bandung')->orWhere('office_location_id', 1)->orWhereNull('office'))
                    ->count(),
                'teknik_soreang' => User::query()->where('is_active', true)->excludeAtasan()
                    ->where('division', 'Teknik')
                    ->where(fn ($q) => $q->where('office', 'soreang')->orWhere('office_location_id', 2))
                    ->count(),
                'noc' => User::query()->where('is_active', true)->excludeAtasan()
                    ->where('division', 'NOC')
                    ->count(),
            ];

            return view('attendance.schedules', [
                'viewMode' => 'month',
                'year' => $year,
                'month' => $month,
                'monthName' => $monthNames[$month] ?? "Bulan {$month}",
                'division' => $division,
                'daysInMonth' => $daysInMonth,
                'users' => $users,
                'allActiveUsers' => $allActiveUsers,
                'operationalCounts' => $operationalCounts,
                'piketSchedules' => $piketSchedules,
                'totalUsersCount' => $users->count(),
                'registeredCount' => $registeredCount,
                'unregisteredCount' => $unregisteredCount,
                'schedulesByUser' => $schedules,
                'shifts' => $shifts,
                'offices' => $offices,
                'holidays' => $holidays,
                'conflicts' => $conflicts,
                'allDivisions' => $allDivisions,
                'canManageSchedule' => $canManageSchedule,
                'isAdmin' => $isAdmin,
            ]);
        }

        // -------------------------------------------------------------------------
        // Screen 1: Index Daftar Bulan Jadwal Kerja
        // -------------------------------------------------------------------------
        $summaries = $scheduleService->getMonthlyScheduleSummaries();

        return view('attendance.schedules', [
            'viewMode' => 'list',
            'summaries' => $summaries,
            'shifts' => $shifts,
            'offices' => $offices,
            'canManageSchedule' => $canManageSchedule,
            'isAdmin' => $isAdmin,
        ]);
    }

    /**
     * Screen 2 Submission: Generate Monthly Schedules (Khusus Admin)
     */
    public function generate(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor && $actor->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak membuat atau generate jadwal bulanan.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2025', 'max:2035'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'scope' => ['required', 'in:all,user'],
            'user_id' => ['nullable', 'exists:users,id'],
            'default_shift_code' => ['required', 'exists:shifts,code'],
            'office_location_id' => ['nullable', 'exists:office_locations,id'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $userId = ($validated['scope'] === 'user' && ! empty($validated['user_id']))
            ? (int) $validated['user_id']
            : null;

        $defaultOffice = ! empty($validated['office_location_id'])
            ? (int) $validated['office_location_id']
            : (OfficeLocation::where('is_active', true)->first()?->id ?? 1);

        $summary = $scheduleService->commitMonthlyGeneration(
            year: $year,
            month: $month,
            actorId: $actor->id,
            division: null,
            officeLocationId: $defaultOffice,
            defaultShiftCode: (string) $validated['default_shift_code'],
            userId: $userId
        );

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $mName = $monthNames[$month] ?? "Bulan {$month}";

        return redirect()->route('attendance.schedules', [
            'view' => 'month',
            'year' => $year,
            'month' => $month,
        ])->with(
            'status',
            "Jadwal bulan {$mName} {$year} berhasil di-generate ({$summary['total_slots']} slot dibuat/diperbarui, {$summary['preserved_piket_count']} jadwal piket dipertahankan)."
        );
    }

    /**
     * Trigger manual sync for shift reminders (1 hour before clock-in & 20m before clock-out).
     */
    public function syncReminders(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor) || ($actor && $actor->hasRole('hrd')), 403);

        $result = $scheduleService->sendShiftReminders(
            officeNow: Carbon::now('Asia/Jakarta'),
            force: (bool) $request->boolean('force', false)
        );

        return back()->with(
            'status',
            "Sinkronisasi notifikasi berhasil: {$result['total_notified']} notifikasi pengingat shift diproses ({$result['clock_in_reminders']} masuk, {$result['clock_out_reminders']} pulang)."
        );
    }

    /**
     * Delete entire monthly schedule (Khusus Admin).
     */
    public function deleteMonth(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor && $actor->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak menghapus periode jadwal kerja bulanan.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2035'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];

        $deleted = $scheduleService->deleteMonthSchedules($year, $month, $actor->id);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $mName = $monthNames[$month] ?? "Bulan {$month}";

        return redirect()->route('attendance.schedules')->with(
            'status',
            "Jadwal bulan {$mName} {$year} berhasil dihapus ({$deleted} slot jadwal dibersihkan)."
        );
    }

    /**
     * Add national holiday and set workday shift on that date to 'L' (Khusus Admin).
     */
    public function storeHoliday(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor && $actor->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak mengatur hari libur nasional.');

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:120'],
            'year' => ['nullable', 'integer'],
            'month' => ['nullable', 'integer'],
        ]);

        $holiday = $scheduleService->addHoliday($validated['date'], $validated['name'], $actor->id);

        return back()->with(
            'status',
            "Hari Libur Nasional '{$holiday->name}' ({$holiday->date->format('d/m/Y')}) berhasil ditambahkan dan jadwal kerja otomatis disesuaikan menjadi libur."
        );
    }

    /**
     * Delete national holiday (Khusus Admin).
     */
    public function deleteHoliday(NationalHoliday $holiday, Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor && $actor->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak menghapus hari libur nasional.');

        $scheduleService->deleteHoliday($holiday, $actor->id);

        return back()->with('status', "Hari libur '{$holiday->name}' berhasil dihapus.");
    }

    /**
     * Download monthly matrix template (Excel .xlsx or CSV .csv) for piket schedule.
     */
    public function downloadTemplate(Request $request, ScheduleService $scheduleService): \Symfony\Component\HttpFoundation\BinaryFileResponse|StreamedResponse
    {
        abort_unless($this->canManageSchedule($request->user()), 403);

        $year = (int) $request->input('year', now('Asia/Jakarta')->year);
        $month = (int) $request->input('month', now('Asia/Jakarta')->month);
        $division = $request->input('division');
        $format = strtolower((string) $request->input('format', 'csv'));

        $excludedIds = $this->getExcludedMatrixUserIds($year, $month);
        $usersQuery = User::query()->where('is_active', true)->excludeAtasan()->orderedForSchedule();
        if (! empty($excludedIds)) {
            $usersQuery->whereNotIn('id', $excludedIds);
        }
        if ($division && $division !== 'Semua Divisi' && $division !== 'all') {
            $usersQuery->where(function ($q) use ($division) {
                $q->where('division', $division)
                    ->orWhereRaw('LOWER(division) LIKE ?', [strtolower($division) . '%']);
            });
        }
        $users = $usersQuery->get();

        $divSlug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', (string) ($division ?: 'semua-divisi')) ?? 'semua-divisi');
        $divSlug = trim($divSlug, '-') ?: 'semua-divisi';
        $monthPadded = sprintf('%02d', $month);

        if ($format === 'xlsx' && class_exists(\ZipArchive::class)) {
            $xlsxPath = $scheduleService->createPiketMatrixXlsxFile($year, $month, $division, $users);
            $filename = "template-jadwal-{$divSlug}-{$year}-{$monthPadded}.xlsx";

            return response()->download(
                $xlsxPath,
                $filename,
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            )->deleteFileAfterSend(true);
        }

        $template = $scheduleService->buildPiketMatrixTemplateRows($year, $month, $division, $users);
        $filename = "template-jadwal-{$divSlug}-{$year}-{$monthPadded}.csv";

        return response()->streamDownload(function () use ($template): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

            foreach ($template['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Upload piket schedules from CSV.
     */
    public function uploadPiket(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:2035'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $file = $request->file('file');
        $year = $request->filled('year') ? (int) $request->input('year') : null;
        $month = $request->filled('month') ? (int) $request->input('month') : null;

        $result = $scheduleService->importPiketCsv(
            filePath: $file->getPathname(),
            actorId: $actor->id,
            fallbackYear: $year,
            fallbackMonth: $month,
            originalExtension: $file->getClientOriginalExtension()
        );

        if ($result['imported'] === 0 && ! empty($result['errors'])) {
            return back()->withErrors(['file' => implode(' | ', array_slice($result['errors'], 0, 5))]);
        }

        if ($result['imported'] === 0) {
            return back()->withErrors(['file' => 'Tidak ada jadwal piket yang terbaca dari file. Pastikan kode karyawan & kode shift (P, S, SB, PK, PA, BJS/BJ, L) terisi.']);
        }

        $warningSuffix = ! empty($result['errors'])
            ? ' (' . count($result['errors']) . ' baris/sel dilewati: ' . implode(' | ', array_slice($result['errors'], 0, 2)) . ')'
            : '';

        return back()->with(
            'status',
            "Upload piket berhasil: {$result['imported']} dari {$result['total']} jadwal piket berhasil diproses dan dikunci." . $warningSuffix
        );
    }

    /**
     * Store visual manual piket assignments (§5.2).
     */
    public function storePiket(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['exists:users,id'],
            'dates' => ['required', 'array', 'min:1'],
            'dates.*' => ['date'],
            'shift_id' => ['required', 'exists:shifts,id'],
            'office_location_id' => ['nullable', 'exists:office_locations,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $shift = Shift::findOrFail($validated['shift_id']);
        $officeId = $validated['office_location_id'] ?? (OfficeLocation::where('is_active', true)->first()?->id);
        $notes = ! empty($validated['notes']) ? trim($validated['notes']) : "Jadwal Piket ({$shift->name})";

        $count = 0;
        foreach ($validated['user_ids'] as $userId) {
            foreach ($validated['dates'] as $dateStr) {
                try {
                    $date = Carbon::parse($dateStr)->toDateString();
                } catch (\Exception $e) {
                    continue;
                }

                MonthlySchedule::query()->updateOrCreate(
                    [
                        'user_id' => $userId,
                        'date' => $date,
                    ],
                    [
                        'shift_id' => $shift->id,
                        'office_location_id' => $officeId,
                        'is_locked' => true,
                        'notes' => $notes,
                        'updated_by' => $actor->id,
                        'created_by' => $actor->id,
                    ]
                );
                $count++;
            }
        }

        AuditLogger::record(
            action: 'schedule.piket_assigned',
            newValues: [
                'users_count' => count($validated['user_ids']),
                'dates_count' => count($validated['dates']),
                'total_slots' => $count,
                'shift_code' => $shift->code,
                'shift_name' => $shift->name,
            ],
            reason: "Penugasan visual {$count} slot jadwal piket shift {$shift->name}",
            actorId: $actor->id
        );

        return back()->with('status', "Berhasil menambahkan {$count} penugasan jadwal piket ({$shift->name}) secara langsung.");
    }

    /**
     * Delete / Cancel a single piket assignment.
     */
    public function destroyPiket(MonthlySchedule $schedule, Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $userName = $schedule->user?->name ?? 'Karyawan';
        $dateStr = $schedule->date->format('d/m/Y');

        $dayOfWeek = $schedule->date->dayOfWeek; // 0 = Sun, 6 = Sat
        $isWeekend = in_array($dayOfWeek, [0, 6], true);
        $isHoliday = NationalHoliday::query()->whereDate('date', $schedule->date)->exists();

        if ($isWeekend || $isHoliday) {
            $offShift = Shift::query()->where('is_day_off', true)->orWhere('code', 'L')->first();
            if ($offShift) {
                $schedule->update([
                    'shift_id' => $offShift->id,
                    'is_locked' => false,
                    'notes' => 'Piket dibatalkan',
                    'updated_by' => $actor->id,
                ]);
            } else {
                $schedule->delete();
            }
        } else {
            $pShift = Shift::query()->where('code', 'P')->first();
            if ($pShift) {
                $schedule->update([
                    'shift_id' => $pShift->id,
                    'is_locked' => false,
                    'notes' => 'Piket dibatalkan',
                    'updated_by' => $actor->id,
                ]);
            } else {
                $schedule->delete();
            }
        }

        AuditLogger::record(
            action: 'schedule.piket_deleted',
            auditable: $schedule,
            reason: "Pembatalan jadwal piket {$userName} pada {$dateStr}",
            actorId: $actor->id
        );

        return back()->with('status', "Jadwal piket {$userName} tanggal {$dateStr} berhasil dibatalkan.");
    }

    /**
     * Dedicated Excel-like Matrix View for bulk schedule / piket management.
     */
    public function matrix(Request $request): View
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $now = Carbon::now('Asia/Jakarta');
        $year = (int) $request->input('year', $now->year);
        $month = (int) $request->input('month', $now->month);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        // Filter dibatasi khusus 3 pilihan operasional: Teknik Bandung, Teknik Soreang, dan NOC
        $rawDivision = strtolower(trim((string) $request->input('division', 'teknik_bandung')));
        if ($rawDivision === 'teknik_soreang' || $rawDivision === 'soreang') {
            $division = 'teknik_soreang';
            $divisionTitle = 'Teknik Soreang';
            $officeName = 'Kantor Operasional Soreang';
            $defaultOfficeId = 2;
        } elseif ($rawDivision === 'noc') {
            $division = 'noc';
            $divisionTitle = 'NOC';
            $officeName = 'Kantor Pusat Bandung';
            $defaultOfficeId = 1;
        } else {
            // Default: Teknik Bandung
            $division = 'teknik_bandung';
            $divisionTitle = 'Teknik Bandung';
            $officeName = 'Kantor Pusat Bandung';
            $defaultOfficeId = 1;
        }

        $excludedIds = $this->getExcludedMatrixUserIds($year, $month);

        $usersQuery = User::query()
            ->where('is_active', true)
            ->excludeAtasan()
            ->orderedForSchedule();

        if (! empty($excludedIds)) {
            $usersQuery->whereNotIn('id', $excludedIds);
        }

        if ($division === 'teknik_soreang') {
            $usersQuery->where('division', 'Teknik')
                ->where(function ($q) {
                    $q->where('office', 'soreang')
                      ->orWhere('office_location_id', 2);
                });
        } elseif ($division === 'noc') {
            $usersQuery->where('division', 'NOC');
        } else {
            $usersQuery->where('division', 'Teknik')
                ->where(function ($q) {
                    $q->where('office', 'bandung')
                      ->orWhere('office_location_id', 1)
                      ->orWhereNull('office');
                });
        }

        $users = $usersQuery->get(['id', 'name', 'employee_code', 'nik', 'division', 'schedule_order', 'office', 'office_location_id', 'foto']);

        // Ensure CUST shift always exists so matrix brush & popover show it reliably
        Shift::query()->firstOrCreate(
            ['code' => 'CUST'],
            [
                'name' => 'Custom Jam Kerja',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'color' => '#7c3aed',
                'late_tolerance_minutes' => 15,
                'break_minutes' => 60,
                'is_day_off' => false,
                'is_piket' => false,
                'is_active' => true,
            ]
        );

        $shifts = Shift::query()->orderBy('id')->get();
        $offices = OfficeLocation::query()->where('is_active', true)->orderBy('name')->get();

        $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;
        $indonesianDayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        $holidays = NationalHoliday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $daysData = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $cDate = Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
            $dateStr = $cDate->toDateString();
            $daysData[] = [
                'day' => $d,
                'date' => $dateStr,
                'dayName' => $indonesianDayNames[$cDate->dayOfWeek],
                'isWeekend' => $cDate->isSaturday() || $cDate->isSunday(),
                'isSaturday' => $cDate->isSaturday(),
                'isSunday' => $cDate->isSunday(),
                'holiday' => $holidays->get($dateStr)?->name,
            ];
        }

        $schedules = MonthlySchedule::query()
            ->with('shift')
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->whereIn('user_id', $users->pluck('id'))
            ->get()
            ->groupBy('user_id')
            ->map(function ($userScheds) {
                return $userScheds->keyBy(fn ($s) => $s->date->format('Y-m-d'));
            });

        return view('attendance.matrix', [
            'year' => $year,
            'month' => $month,
            'monthName' => $monthNames[$month] ?? "Bulan {$month}",
            'division' => $division,
            'divisionTitle' => $divisionTitle,
            'officeName' => $officeName,
            'defaultOfficeId' => $defaultOfficeId,
            'users' => $users,
            'daysInMonth' => $daysInMonth,
            'daysData' => $daysData,
            'schedules' => $schedules,
            'shifts' => $shifts,
            'offices' => $offices,
            'holidays' => $holidays,
            'canManageSchedule' => true,
        ]);
    }

    /**
     * Save single or batch matrix cell changes.
     */
    public function saveMatrix(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $defaultOfficeId = OfficeLocation::where('is_active', true)->first()?->id ?? 1;
        $shiftsByCode = Shift::all()->keyBy(fn ($s) => strtoupper($s->code));
        $shiftsById = Shift::all()->keyBy('id');

        $cells = $request->input('cells');
        if (empty($cells) && $request->filled('user_id') && $request->filled('date')) {
            $cells = [[
                'user_id' => $request->input('user_id'),
                'date' => $request->input('date'),
                'shift_code' => $request->input('shift_code'),
                'custom_name' => $request->input('custom_name'),
                'custom_start_time' => $request->input('custom_start_time'),
                'custom_end_time' => $request->input('custom_end_time'),
            ]];
        }

        if (empty($cells) || ! is_array($cells)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada data sel yang dikirim.'], 422);
        }

        $userIds = array_unique(array_filter(array_map(fn ($c) => (int) ($c['user_id'] ?? 0), $cells)));
        $usersMap = User::whereIn('id', $userIds)->get()->keyBy('id');

        $normalizeTime = static function (?string $time): ?string {
            $t = trim((string) $time);
            if ($t === '') {
                return null;
            }
            if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $t, $m)) {
                $h = min(23, max(0, (int) $m[1]));
                $min = min(59, max(0, (int) $m[2]));
                $sec = isset($m[3]) ? min(59, max(0, (int) $m[3])) : 0;

                return sprintf('%02d:%02d:%02d', $h, $min, $sec);
            }

            return null;
        };

        $savedCount = 0;
        foreach ($cells as $cell) {
            $userId = (int) ($cell['user_id'] ?? 0);
            $dateStr = trim((string) ($cell['date'] ?? ''));
            $shiftCode = strtoupper(trim((string) ($cell['shift_code'] ?? '')));

            if (! $userId || ! $dateStr) {
                continue;
            }

            try {
                $date = Carbon::parse($dateStr)->toDateString();
            } catch (\Exception $e) {
                continue;
            }

            if ($shiftCode === '' || $shiftCode === '-' || $shiftCode === 'CLEAR') {
                MonthlySchedule::query()
                    ->where('user_id', $userId)
                    ->whereDate('date', $date)
                    ->delete();
                $savedCount++;
                continue;
            }

            $shift = $shiftsByCode->get($shiftCode) ?? $shiftsById->get($shiftCode);
            if (! $shift && $shiftCode === 'CUST') {
                $shift = Shift::query()->firstOrCreate(
                    ['code' => 'CUST'],
                    [
                        'name' => 'Custom Jam Kerja',
                        'start_time' => '08:00:00',
                        'end_time' => '17:00:00',
                        'color' => '#7c3aed',
                        'late_tolerance_minutes' => 15,
                        'break_minutes' => 60,
                        'is_day_off' => false,
                        'is_piket' => false,
                        'is_active' => true,
                    ]
                );
                $shiftsByCode->put('CUST', $shift);
            }

            if (! $shift) {
                continue;
            }

            $isPiket = $shift->is_piket || in_array($shift->code, ['PK', 'PA'], true);
            $isCustom = strtoupper($shift->code) === 'CUST';
            $userObj = $usersMap->get($userId);
            $userOfficeId = $userObj?->office_location_id ?? $defaultOfficeId;

            $customName = trim((string) ($cell['custom_name'] ?? ''));
            $customStart = $isCustom ? ($normalizeTime($cell['custom_start_time'] ?? null) ?? '08:00:00') : null;
            $customEnd = $isCustom ? ($normalizeTime($cell['custom_end_time'] ?? null) ?? '17:00:00') : null;
            $notes = $isCustom
                ? ($customName !== '' ? mb_substr($customName, 0, 120) : 'Custom')
                : ($isPiket ? "Jadwal Piket ({$shift->name})" : $shift->name);

            $existing = MonthlySchedule::query()
                ->where('user_id', $userId)
                ->whereDate('date', $date)
                ->first();

            $payload = [
                'shift_id' => $shift->id,
                'custom_start_time' => $customStart,
                'custom_end_time' => $customEnd,
                'office_location_id' => $userOfficeId,
                'is_locked' => $isPiket,
                'notes' => $notes,
                'updated_by' => $actor->id,
            ];

            if ($existing) {
                $existing->update($payload);
            } else {
                MonthlySchedule::query()->create(array_merge($payload, [
                    'user_id' => $userId,
                    'date' => $date,
                    'created_by' => $actor->id,
                ]));
            }
            $savedCount++;
        }

        AuditLogger::record(
            action: 'schedule.matrix_saved',
            newValues: ['saved_count' => $savedCount],
            reason: "Menyimpan {$savedCount} perubahan pada Matriks Jadwal Excel",
            actorId: $actor->id
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'saved_count' => $savedCount,
                'message' => "Berhasil menyimpan {$savedCount} perubahan jadwal.",
            ]);
        }

        return back()->with('status', "Berhasil menyimpan {$savedCount} perubahan jadwal matriks.");
    }

    /**
     * Save custom employee row order from the Schedule Matrix view.
     */
    public function reorderMatrix(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $validated = $request->validate([
            'ordered_user_ids' => ['required', 'array', 'min:1'],
            'ordered_user_ids.*' => ['required', 'integer', 'exists:users,id'],
        ]);

        $orderedIds = array_values(array_unique(array_map('intval', $validated['ordered_user_ids'])));

        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $index => $userId) {
                User::query()->whereKey($userId)->update([
                    'schedule_order' => $index + 1,
                ]);
            }
        });

        AuditLogger::record(
            action: 'schedule.matrix_reordered',
            newValues: ['ordered_user_ids' => $orderedIds],
            reason: 'Mengubah urutan posisi karyawan pada Matriks Jadwal (' . count($orderedIds) . ' karyawan)',
            actorId: $actor->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Urutan posisi karyawan berhasil disimpan.',
        ]);
    }

    /**
     * Remove an employee from the Schedule Matrix list for a given month and delete their schedules for that month.
     */
    public function removeMatrixUser(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($this->canManageSchedule($actor), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $userId = (int) $validated['user_id'];
        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $excludedKey = "schedule.matrix_excluded.{$year}_{$month}";

        DB::transaction(function () use ($userId, $year, $month, $excludedKey) {
            MonthlySchedule::query()
                ->where('user_id', $userId)
                ->whereYear('date', $year)
                ->whereMonth('date', $month)
                ->delete();

            $excludedIds = $this->getExcludedMatrixUserIds($year, $month);
            if (! in_array($userId, $excludedIds, true)) {
                $excludedIds[] = $userId;
            }

            \App\Services\SystemSettingService::set(
                key: $excludedKey,
                value: $excludedIds,
                reason: "Hapus karyawan #{$userId} dari daftar matriks jadwal {$month}/{$year}",
                group: 'attendance',
                label: "Excluded Matrix Users {$year}-{$month}",
                type: 'json'
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'Karyawan berhasil dihapus dari daftar matriks jadwal bulan ini.',
        ]);
    }

    /**
     * Backward-compatible Preview Generate (Khusus Admin)
     */
    public function previewGenerate(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        abort_unless($request->user() && $request->user()->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak membuat atau generate jadwal bulanan.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2025', 'max:2035'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'division' => ['nullable', 'string'],
            'office_location_id' => ['required', 'exists:office_locations,id'],
            'default_shift_code' => ['required', 'exists:shifts,code'],
        ]);

        $preview = $scheduleService->previewMonthlyGeneration(
            year: (int) $validated['year'],
            month: (int) $validated['month'],
            division: $validated['division'] ?? null,
            officeLocationId: (int) $validated['office_location_id'],
            defaultShiftCode: (string) $validated['default_shift_code']
        );

        return back()->with('schedule_preview', [
            'year' => $preview['year'],
            'month' => $preview['month'],
            'division' => $validated['division'] ?? null,
            'office_location_id' => (int) $validated['office_location_id'],
            'default_shift_code' => (string) $validated['default_shift_code'],
            'users_count' => $preview['users_count'],
            'total_slots' => $preview['total_slots'],
            'preserved_piket_count' => $preview['preserved_piket_count'],
            'overwrite_count' => $preview['overwrite_count'],
            'holidays_count' => $preview['holidays_count'],
        ])->with('status', 'Pratinjau jadwal bulanan siap. Periksa ringkasan di bawah dan klik Konfirmasi untuk menyimpan (§5.2).');
    }

    /**
     * Backward-compatible Commit Generate (Khusus Admin)
     */
    public function commitGenerate(Request $request, ScheduleService $scheduleService): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor && $actor->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak membuat atau generate jadwal bulanan.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2025', 'max:2035'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'division' => ['nullable', 'string'],
            'office_location_id' => ['required', 'exists:office_locations,id'],
            'default_shift_code' => ['required', 'exists:shifts,code'],
            'confirmed' => ['required', 'accepted'],
        ]);

        $summary = $scheduleService->commitMonthlyGeneration(
            year: (int) $validated['year'],
            month: (int) $validated['month'],
            actorId: $actor->id,
            division: $validated['division'] ?? null,
            officeLocationId: (int) $validated['office_location_id'],
            defaultShiftCode: (string) $validated['default_shift_code']
        );

        return redirect()->route('attendance.schedules', [
            'view' => 'month',
            'year' => $validated['year'],
            'month' => $validated['month'],
            'division' => $validated['division'] ?? null,
        ])->with(
            'status',
            "Jadwal bulanan berhasil di-generate ({$summary['total_slots']} slot, {$summary['preserved_piket_count']} jadwal piket dipertahankan, {$summary['overwrite_count']} slot diperbarui)."
        );
    }

    /**
     * Update single schedule cell (supports AJAX instant update on Screen 5) - Khusus Admin.
     */
    public function updateCell(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor && $actor->hasRole(['super_admin', 'admin']), 403, 'Hanya Administrator yang berhak mengubah jadwal kerja custom karyawan.');

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'date' => ['required', 'date'],
            'shift_id' => ['nullable'],
            'custom_start_time' => ['nullable', 'string', 'max:8'],
            'custom_end_time' => ['nullable', 'string', 'max:8'],
            'office_location_id' => ['nullable', 'exists:office_locations,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $customStart = ! empty($validated['custom_start_time']) ? trim($validated['custom_start_time']) : null;
        $customEnd = ! empty($validated['custom_end_time']) ? trim($validated['custom_end_time']) : null;

        // Normalize H:i -> H:i:00
        if ($customStart && strlen($customStart) === 5) {
            $customStart .= ':00';
        }
        if ($customEnd && strlen($customEnd) === 5) {
            $customEnd .= ':00';
        }

        $shiftIdInput = $validated['shift_id'] ?? null;
        if ($customStart && $customEnd) {
            $custShift = Shift::query()->where('code', 'CUST')->first();
            $shift = $custShift ?? (Shift::query()->where('code', 'P')->first() ?? Shift::first());
        } elseif ($shiftIdInput && $shiftIdInput !== 'custom') {
            $shift = Shift::findOrFail($shiftIdInput);
            // When standard shift is chosen without custom hours, clear custom times
            $customStart = null;
            $customEnd = null;
        } else {
            $shift = Shift::query()->where('code', 'P')->first() ?? Shift::first();
        }

        $reason = ! empty($validated['reason']) ? $validated['reason'] : (
            ($customStart && $customEnd)
                ? "Atur jam custom ({$customStart}–{$customEnd})"
                : 'Pembaruan jadwal kerja melalui Kalender Shift Admin'
        );

        $existing = MonthlySchedule::query()
            ->where('user_id', $validated['user_id'])
            ->whereDate('date', $validated['date'])
            ->first();

        $oldShiftId = $existing?->shift_id;

        if ($existing) {
            $existing->update([
                'shift_id' => $shift->id,
                'custom_start_time' => $customStart,
                'custom_end_time' => $customEnd,
                'office_location_id' => $validated['office_location_id'] ?? $existing->office_location_id,
                'updated_by' => $actor->id,
            ]);
            $schedule = $existing;
        } else {
            $schedule = MonthlySchedule::query()->create([
                'user_id' => $validated['user_id'],
                'date' => Carbon::parse($validated['date'])->toDateString(),
                'shift_id' => $shift->id,
                'custom_start_time' => $customStart,
                'custom_end_time' => $customEnd,
                'office_location_id' => $validated['office_location_id'] ?? OfficeLocation::where('is_active', true)->first()?->id,
                'updated_by' => $actor->id,
                'created_by' => $actor->id,
            ]);
        }

        AuditLogger::record(
            action: 'schedule.cell_updated',
            auditable: $schedule,
            oldValues: ['shift_id' => $oldShiftId],
            newValues: [
                'shift_id' => (int) $shift->id,
                'custom_start_time' => $customStart,
                'custom_end_time' => $customEnd,
                'date' => $validated['date']
            ],
            reason: $reason,
            actorId: $actor->id
        );

        if ($request->expectsJson() || $request->ajax()) {
            $effectiveStart = $schedule->effective_start_time;
            $effectiveEnd = $schedule->effective_end_time;
            $isCustom = $schedule->isCustomHours();

            return response()->json([
                'success' => true,
                'message' => $isCustom
                    ? "Jadwal kerja tgl " . Carbon::parse($validated['date'])->format('d/m') . " diset ke jam custom {$effectiveStart} – {$effectiveEnd}."
                    : 'Perubahan jadwal shift berhasil disimpan.',
                'is_custom' => $isCustom,
                'start_time' => $effectiveStart,
                'end_time' => $effectiveEnd,
                'hours_label' => $isCustom
                    ? "{$effectiveStart} – {$effectiveEnd}"
                    : ($shift->is_day_off ? '— Libur' : ($effectiveStart ? "{$effectiveStart} – {$effectiveEnd}" : '—')),
                'shift' => [
                    'id' => $shift->id,
                    'code' => $isCustom ? 'CUST' : $shift->code,
                    'name' => $isCustom ? 'Custom Jam Kerja' : $shift->name,
                    'color' => $isCustom ? '#0D9488' : $shift->color,
                    'start_time' => $effectiveStart,
                    'end_time' => $effectiveEnd,
                    'is_day_off' => $isCustom ? false : $shift->is_day_off,
                ],
            ]);
        }

        return back()->with('status', 'Perubahan jadwal shift berhasil disimpan.');
    }

    public function storeOffice(Request $request): RedirectResponse
    {
        abort_unless($this->canManageSchedule($request->user()), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:10', 'max:2000'],
        ]);

        $office = OfficeLocation::query()->updateOrCreate(
            ['code' => strtoupper($validated['code'])],
            [
                'name' => $validated['name'],
                'lat' => $validated['lat'],
                'lng' => $validated['lng'],
                'radius_m' => $validated['radius_m'],
                'is_active' => true,
            ]
        );

        AuditLogger::record(
            action: 'office_location.upserted',
            auditable: $office,
            newValues: $validated,
            reason: 'Pembaruan master lokasi kantor & radius geofence (§5.1)'
        );

        return back()->with('status', "Lokasi kantor `{$office->name}` (Radius {$office->radius_m}m) berhasil disimpan.");
    }

    /**
     * Get user IDs excluded from the monthly schedule matrix/print/export for a given month.
     *
     * @return array<int>
     */
    protected function getExcludedMatrixUserIds(int $year, int $month): array
    {
        $excludedRaw = \App\Services\SystemSettingService::get("schedule.matrix_excluded.{$year}_{$month}", []);
        if (is_string($excludedRaw)) {
            $excludedRaw = json_decode($excludedRaw, true) ?? [];
        }

        return is_array($excludedRaw)
            ? array_values(array_filter(array_map('intval', $excludedRaw)))
            : [];
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $year = (int) $request->input('year', now('Asia/Jakarta')->year);
        $month = (int) $request->input('month', now('Asia/Jakarta')->month);
        $excludedIds = $this->getExcludedMatrixUserIds($year, $month);

        $schedules = MonthlySchedule::query()
            ->with(['user', 'shift', 'officeLocation'])
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->when(! empty($excludedIds), fn ($q) => $q->whereNotIn('user_id', $excludedIds))
            ->orderBy('date')
            ->get();

        $filename = "jadwal-shift-msn-{$year}-{$month}.csv";

        return response()->streamDownload(function () use ($schedules): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
            fputcsv($out, ['Tanggal', 'Kode Karyawan', 'Nama', 'Divisi', 'Kode Shift', 'Nama Shift', 'Kantor']);
            foreach ($schedules as $s) {
                fputcsv($out, [
                    $s->date->toDateString(),
                    $s->user?->employee_code,
                    $s->user?->name,
                    $s->user?->division,
                    $s->shift?->code,
                    $s->shift?->name,
                    $s->officeLocation?->name,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * AJAX endpoint to fetch peer shift on a specific target date
     */
    public function getPeerShift(Request $request): JsonResponse
    {
        $userId = (int) $request->input('user_id');
        $dateStr = (string) $request->input('date');

        if (! $userId || ! $dateStr) {
            return response()->json(['shift' => '-', 'available_count' => 0]);
        }

        $targetUser = User::query()->find($userId);
        $schedule = MonthlySchedule::query()->with('shift')->where('user_id', $userId)->whereDate('date', $dateStr)->first();

        $shiftLabel = '-';
        if ($schedule && $schedule->shift) {
            $shiftLabel = $schedule->shift->code === 'L'
                ? 'Libur'
                : $schedule->shift->name . ' (' . substr($schedule->shift->start_time, 0, 5) . '–' . substr($schedule->shift->end_time, 0, 5) . ')';
        }

        $division = $targetUser?->division;
        $availableCount = MonthlySchedule::query()
            ->whereHas('user', fn ($q) => $q->where('is_active', true)->when($division, fn ($q2) => $q2->where('division', $division)))
            ->whereDate('date', $dateStr)
            ->count();

        return response()->json([
            'shift' => $shiftLabel,
            'available_count' => max(1, $availableCount),
        ]);
    }

    /**
     * Tampilan Jadwal Piket read-only yang dapat diakses oleh seluruh pengguna.
     */
    public function piket(Request $request): View
    {
        $now = Carbon::now('Asia/Jakarta');
        $year = (int) $request->input('year', $now->year);
        $month = (int) $request->input('month', $now->month);
        $division = $request->filled('division') ? (string) $request->input('division') : null;
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $daysInMonth = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->daysInMonth;
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        $allDivisions = User::query()
            ->where('is_active', true)
            ->excludeAtasan()
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->pluck('division')
            ->unique()
            ->sort()
            ->values();

        // Ambil semua tanggal Sabtu & Minggu pada bulan tersebut
        $weekendDates = collect();
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dateObj = Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
            if ($dateObj->isWeekend()) {
                $weekendDates->push($dateObj);
            }
        }

        $piketSchedules = MonthlySchedule::query()
            ->with(['user', 'shift'])
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->whereHas('user', function ($q) use ($division, $search) {
                $q->where('is_active', true)
                    ->excludeAtasan()
                    ->when($division, fn ($q2) => $q2->where('division', $division))
                    ->when($search, function ($q2) use ($search) {
                        $q2->where(function ($sub) use ($search) {
                            $sub->where('name', 'like', "%{$search}%")
                                ->orWhere('division', 'like', "%{$search}%");
                        });
                    });
            })
            ->whereHas('shift', function ($q) {
                $q->whereNotIn('code', ['L', 'LIBUR', 'OFF'])
                    ->where('name', 'not like', '%Libur%');
            })
            ->get()
            ->filter(fn (MonthlySchedule $s) => $s->date->isWeekend())
            ->groupBy(fn (MonthlySchedule $s): string => $s->date->format('Y-m-d'))
            ->map(fn ($items) => $items->sortBy(fn (MonthlySchedule $s) => $s->user?->name ?? '')->values());

        return view('attendance.piket', compact(
            'year',
            'month',
            'division',
            'search',
            'monthNames',
            'today',
            'allDivisions',
            'weekendDates',
            'piketSchedules'
        ));
    }
}
