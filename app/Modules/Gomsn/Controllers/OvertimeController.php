<?php

namespace App\Modules\Gomsn\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Lembur;
use App\Modules\Gomsn\Services\OvertimeService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OvertimeController extends Controller
{
    public function __construct(
        protected OvertimeService $overtimeService,
    ) {}

    /**
     * Check if user has supervisor role for overtime approval (§8.2).
     */
    public function isAtasanUser(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('gomsn.lembur.approve')
            || $user->hasRole(['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi', 'super_admin', 'admin']);
    }

    /**
     * Display list of overtime requests (§8.2).
     * For Atasan: Displays overtime submissions from employees of the same division.
     * For HRD: Views overtime approved by atasan and can submit personal overtime.
     * For Finance: Reviews & approves overtime that has been approved by atasan for payment.
     * For regular employee: Displays their own overtime submissions.
     */
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $user = $request->user();
        $isAtasan = $this->isAtasanUser($user);
        $isFinance = $user->hasRole('finance');
        $isHrd = $user->hasRole('hrd');
        $isSuperAdmin = $user->hasRole(['super_admin', 'admin', 'ceo']);
        $isAdminOnly = $user->hasRole(['super_admin', 'admin']);
        $canFilterDivisi = ($isSuperAdmin || $isHrd || $isFinance);
        $canExport = ($isSuperAdmin || $isHrd || $isFinance || $isAtasan);

        $hasBulanParam = $request->has('bulan');
        $rawBulan = $request->input('bulan');
        $isFilterUnprocessed = false;

        $selectedBulan = ! $hasBulanParam
            ? Carbon::now()->month
            : (($rawBulan === 'all' || $rawBulan === '' || $rawBulan === 'unprocessed') ? 'all' : (int) $rawBulan);

        $hasTahunParam = $request->has('tahun');
        $rawTahun = $request->input('tahun');
        $selectedTahun = ! $hasTahunParam
            ? Carbon::now()->year
            : (($rawTahun === 'all' || $rawTahun === '') ? 'all' : (int) $rawTahun);

        $selectedStatus = (string) $request->input('status', 'all');
        $selectedUserId = $user->hasRole('ceo') ? null : $request->input('user_id');
        $searchKaryawan = $request->input('cari_karyawan');
        $selectedDivisi = $request->input('divisi');
        $viewMode = $request->input('view_mode', 'karyawan'); // 'karyawan' atau 'saya' (khusus HRD)

        $baseQuery = Lembur::query()->with(['user', 'atasan', 'approver', 'payer']);

        if ($isFinance && ! $isSuperAdmin) {
            // Finance mengapprove / membayar pengajuan lembur yang sudah disetujui atasan
            $baseQuery->whereIn('status', ['approved', 'approved_atasan', 'paid']);
        } elseif ($isHrd && ! $isSuperAdmin) {
            // HRD tidak melakukan approve, hanya memonitor lembur yang sudah disetujui atasan (atau lembur miliknya sendiri pada mode 'saya')
            if ($viewMode === 'saya') {
                $baseQuery->where('user_id', $user->id);
            } else {
                // Mode 'karyawan': khusus melihat lembur seluruh staf yang sudah disetujui atasan
                $baseQuery->where('user_id', '!=', $user->id)
                    ->whereIn('status', ['approved', 'approved_atasan', 'paid']);
            }
        } elseif ($isAtasan && ! $isSuperAdmin && ! $isFinance) {
            // Atasan HANYA melihat pengajuan lembur milik bawahan
            $baseQuery->where('user_id', '!=', $user->id);
            $baseQuery->where(function ($q) use ($user) {
                $q->where('atasan_id', $user->id);
                if (! empty($user->division)) {
                    $q->orWhereHas('user', function ($qu) use ($user) {
                        $qu->whereRaw('LOWER(division) = ?', [strtolower($user->division)]);
                    });
                }
            });
        } elseif (! $isSuperAdmin) {
            // Karyawan biasa hanya melihat lembur miliknya sendiri
            $baseQuery->where('user_id', $user->id);
        }

        // Filter Cari Karyawan
        if ($request->filled('cari_karyawan')) {
            $baseQuery->whereHas('user', function ($q) use ($searchKaryawan) {
                $q->where('name', 'like', "%{$searchKaryawan}%")
                  ->orWhere('username', 'like', "%{$searchKaryawan}%")
                  ->orWhere('employee_code', 'like', "%{$searchKaryawan}%");
            });
        }

        // Filter Divisi (Khusus SuperAdmin, HRD, dan Finance. Atasan hanya menangani bawahan se-divisinya)
        if ($canFilterDivisi && $request->filled('divisi') && $selectedDivisi !== 'all' && $selectedDivisi !== 'Semua Divisi') {
            $baseQuery->whereHas('user', function ($q) use ($selectedDivisi) {
                $q->whereRaw('LOWER(division) = ?', [strtolower($selectedDivisi)]);
            });
        }

        // Filter status jika dipilih eksplisit
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $baseQuery->where('status', $request->input('status'));
        }

        // Status pending yang relevan dengan peran pengguna untuk aksi persetujuan/pembayaran
        if (($isHrd || $isFinance) && ! $isSuperAdmin && $viewMode !== 'saya') {
            // HRD dan Finance tidak memiliki antrean pending approval (pembayaran dilakukan langsung via toggle on/off pada kartu)
            $pendingStatus = null;
        } else {
            $pendingStatus = 'pending';
        }

        $bulanNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $pendingPerMonth = collect();
        $unprocessedPreviousCount = 0;
        $unprocessedTotalCount = 0;
        $previousMonthsWithPending = [];

        // Filter Periode Bulan & Tahun (mendukung 'all' untuk seluruh periode saat menuju item perlu tindakan)
        $monthBaseQuery = clone $baseQuery;
        if ($selectedTahun !== 'all' && $selectedBulan !== 'all') {
            $startPeriod = Carbon::create((int) $selectedTahun, (int) $selectedBulan, 1)->startOfMonth()->startOfDay()->toDateTimeString();
            $endPeriod = Carbon::create((int) $selectedTahun, (int) $selectedBulan, 1)->endOfMonth()->endOfDay()->toDateTimeString();
            $monthBaseQuery->whereBetween('tanggal', [$startPeriod, $endPeriod]);
        } elseif ($selectedTahun !== 'all') {
            $monthBaseQuery->whereYear('tanggal', (int) $selectedTahun);
        } elseif ($selectedBulan !== 'all') {
            $monthBaseQuery->whereMonth('tanggal', (int) $selectedBulan);
        }

        // Export Excel / CSV jika diminta
        if ($request->has('export') && $request->input('export') === 'excel') {
            if (! $canExport) {
                abort(403, 'Aksi export tidak diizinkan untuk role karyawan.');
            }
            return $this->exportOvertime(
                clone $monthBaseQuery,
                is_numeric($selectedBulan) ? (int) $selectedBulan : 0,
                is_numeric($selectedTahun) ? (int) $selectedTahun : 0
            );
        }

        // Summary counts
        if ($selectedUserId) {
            $userMonthQuery = (clone $monthBaseQuery)->where('user_id', $selectedUserId);
            $totalLemburCount = (clone $userMonthQuery)->count();
            $menungguCount = $pendingStatus ? (clone $userMonthQuery)->whereIn('status', (array) $pendingStatus)->count() : 0;
            $disetujuiCount = (clone $userMonthQuery)->whereIn('status', ['approved', 'approved_atasan', 'paid'])->count();
            $ditolakCount = (clone $userMonthQuery)->where('status', 'rejected')->count();
        } else {
            $totalLemburCount = (clone $monthBaseQuery)->count();
            $menungguCount = $pendingStatus ? (clone $monthBaseQuery)->whereIn('status', (array) $pendingStatus)->count() : 0;
            $disetujuiCount = (clone $monthBaseQuery)->whereIn('status', ['approved', 'approved_atasan', 'paid'])->count();
            $ditolakCount = (clone $monthBaseQuery)->where('status', 'rejected')->count();
        }

        // Calculate employee summary cards (Untuk Finance, HRD, Atasan, SuperAdmin)
        $employeeStats = [];
        if ($isAtasan || $isFinance || $isHrd || $isSuperAdmin) {
            $monthLemburs = (clone $monthBaseQuery)->get();
            $groupedByEmployee = $monthLemburs->groupBy('user_id');
            foreach ($groupedByEmployee as $uid => $items) {
                $employeeUser = $items->first()->user;
                if (! $employeeUser) {
                    continue;
                }
                $totalNominal = $items->sum(fn ($i) => (int) $i->nominal);
                $paidCount = $items->where('status', 'paid')->count();
                $unpaidCount = $items->whereIn('status', ['approved', 'approved_atasan'])->count();
                // is_paid: semua lembur karyawan yang disetujui sudah lunas/dibayarkan
                $isPaid = ($items->count() > 0 && $unpaidCount === 0 && $paidCount > 0);

                $employeeStats[] = [
                    'user' => $employeeUser,
                    'total_days' => $items->pluck('tanggal')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->count(),
                    'total_count' => $items->count(),
                    'total_nominal' => $totalNominal,
                    'pending_count' => $pendingStatus ? $items->whereIn('status', (array) $pendingStatus)->count() : 0,
                    'approved_count' => $items->whereIn('status', ['approved', 'approved_atasan', 'paid'])->count(),
                    'rejected_count' => $items->where('status', 'rejected')->count(),
                    'is_paid' => $isPaid,
                    'paid_count' => $paidCount,
                    'unpaid_count' => $unpaidCount,
                ];
            }

            // Prioritaskan urutan karyawan yang memiliki pengajuan menunggu persetujuan (jika relevan)
            usort($employeeStats, function ($a, $b) {
                if ($b['pending_count'] === $a['pending_count']) {
                    return $b['total_count'] <=> $a['total_count'];
                }
                return $b['pending_count'] <=> $a['pending_count'];
            });
        }

        // Detail list query
        $query = clone $monthBaseQuery;
        $detailEmployee = null;
        $totalNominalLembur = 0;
        $totalCountLembur = 0;

        $isRegularEmployee = (! $isAtasan && ! $isFinance && ! $isHrd && ! $isSuperAdmin) || ($isHrd && $viewMode === 'saya');
        $effectiveUserId = $selectedUserId ?: ($isRegularEmployee ? $user->id : null);

        if ($effectiveUserId) {
            if ($selectedUserId) {
                $query->where('user_id', $selectedUserId);
            }
            $detailEmployee = \App\Models\User::find($effectiveUserId);
            $allSelectedUserLemburs = (clone $query)->get();
            $totalNominalLembur = $allSelectedUserLemburs->sum(fn ($i) => (int) $i->nominal);
            $totalCountLembur = $allSelectedUserLemburs->count();
        } else {
            $totalNominalLembur = isset($monthLemburs) ? $monthLemburs->sum(fn ($i) => (int) $i->nominal) : (clone $monthBaseQuery)->get()->sum(fn ($i) => (int) $i->nominal);
            $totalCountLembur = $totalLemburCount;
        }

        $lemburList = $query->orderBy('tanggal', 'desc')->orderBy('created_at', 'desc')->paginate(25)->withQueryString();
        $pendingLemburCount = $menungguCount;

        // Daftar divisi untuk filter dropdown
        $divisions = \App\Models\User::whereNotNull('division')
            ->where('division', '!=', '')
            ->pluck('division')
            ->unique()
            ->values()
            ->toArray();
        if (empty($divisions)) {
            $divisions = ['Teknik', 'NOC', 'Umum', 'Finance', 'HRD'];
        }

        return view('gomsn.overtime.index', compact(
            'lemburList',
            'isAtasan',
            'isFinance',
            'isHrd',
            'isSuperAdmin',
            'isAdminOnly',
            'pendingLemburCount',
            'selectedBulan',
            'selectedTahun',
            'selectedStatus',
            'selectedUserId',
            'detailEmployee',
            'totalLemburCount',
            'menungguCount',
            'disetujuiCount',
            'ditolakCount',
            'employeeStats',
            'searchKaryawan',
            'selectedDivisi',
            'divisions',
            'totalNominalLembur',
            'totalCountLembur',
            'viewMode',
            'isFilterUnprocessed',
            'pendingPerMonth',
            'unprocessedPreviousCount',
            'unprocessedTotalCount',
            'previousMonthsWithPending',
            'canFilterDivisi',
            'canExport'
        ));
    }

    /**
     * Export overtime data to CSV (Excel compatible).
     */
    protected function exportOvertime($query, int $bulan, int $tahun): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filename = "Lembur_{$tahun}_{$bulan}_" . date('Ymd_His') . ".csv";

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Excel
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'NO', 'NOMOR LEMBUR', 'NAMA KARYAWAN', 'DIVISI', 'TANGGAL', 'JENIS',
                'JAM MULAI', 'JAM SELESAI', 'DURASI (MENIT)', 'DURASI (JAM)', 'ALASAN',
                'STATUS', 'UANG LEMBUR (RP)', 'DISETUJUI OLEH', 'TANGGAL DISETUJUI'
            ]);

            $no = 1;
            $query->orderBy('tanggal', 'asc')->chunk(200, function ($items) use ($handle, &$no) {
                foreach ($items as $item) {
                    $hours = floor($item->durasi_menit / 60);
                    $mins = $item->durasi_menit % 60;
                    $durasiStr = "{$hours} jam " . sprintf('%02d menit', $mins);
                    // Pada Export Laporan (Excel/PDF): Dibulatkan ke bawah ke kelipatan Rp 1.000 (floor($uang / 1000) * 1000)
                    $uangLembur = (int) $item->nominal_export;

                    fputcsv($handle, [
                        $no++,
                        $item->nomor_lembur,
                        $item->user?->name ?? '-',
                        $item->user?->division ?? '-',
                        $item->tanggal?->format('Y-m-d') ?? '-',
                        $item->jenis_lembur ?? 'Lembur',
                        $item->jam_mulai?->format('H:i') ?? '-',
                        $item->jam_selesai?->format('H:i') ?? '-',
                        $item->durasi_menit,
                        $durasiStr,
                        (trim((string) ($item->alasan ?? '')) !== '' && trim((string) $item->alasan) !== '0') ? $item->alasan : '-',
                        $item->status,
                        $uangLembur,
                        $item->approver?->name ?? '-',
                        $item->approved_at?->format('Y-m-d H:i') ?? '-'
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Update overtime by supervisor or Admin (anytime, including status override) (§8.2).
     */
    public function update(Request $request, Lembur $lembur): RedirectResponse
    {
        $user = $request->user();
        $isAdminOnly = $user->hasRole(['super_admin', 'admin']);

        if ($user->hasRole('ceo') && ! $isAdminOnly) {
            abort(403, 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        if (! $this->isAtasanUser($user) && ! $isAdminOnly && ! $user->hasRole('hrd')) {
            abort(403, 'Anda tidak memiliki hak otorisasi untuk mengedit lembur karyawan.');
        }

        if (! $isAdminOnly && ! $user->hasRole('hrd')) {
            $isSameDivision = $lembur->user && $lembur->user->division && $user->division && strtolower($lembur->user->division) === strtolower($user->division);
            $isDesignated = $lembur->atasan_id === $user->id;

            if (! $isSameDivision && ! $isDesignated) {
                abort(403, 'Pengajuan lembur ini berasal dari divisi yang berbeda.');
            }
        }

        $rules = [
            'tanggal' => ['required', 'date'],
            'jenis_lembur' => ['nullable', 'string', 'max:80'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i'],
            'alasan' => ['required', 'string', 'max:255'],
        ];

        if ($isAdminOnly) {
            $rules['status'] = ['nullable', 'in:pending,approved_atasan,paid,rejected'];
            $rules['rejection_reason'] = ['nullable', 'string', 'max:255'];
            $rules['payment_reference'] = ['nullable', 'string', 'max:100'];
        }

        $validated = $request->validate($rules, [
            'alasan.required' => 'Alasan lembur wajib diisi.',
            'alasan.max' => 'Alasan lembur maksimal 255 karakter.',
        ]);

        try {
            $this->overtimeService->updateOvertime(
                lembur: $lembur,
                tanggal: $validated['tanggal'],
                jamMulai: $validated['jam_mulai'],
                jamSelesai: $validated['jam_selesai'],
                alasan: $validated['alasan'],
                jenisLembur: $validated['jenis_lembur'] ?? 'Lembur Hari Kerja',
                actor: $user,
                bypassMaxDuration: $isAdminOnly
            );

            if ($isAdminOnly && ! empty($validated['status'])) {
                $this->overtimeService->applyAdminStatus(
                    lembur: $lembur->fresh(),
                    actor: $user,
                    targetStatus: (string) $validated['status'],
                    rejectionReason: $validated['rejection_reason'] ?? null,
                    paymentReference: $validated['payment_reference'] ?? null
                );
            }

            return back()
                ->with('status', "Pengajuan lembur {$lembur->nomor_lembur} berhasil diperbarui.")
                ->with('target_lembur_id', $lembur->id);
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Delete overtime request anytime (Admin only).
     */
    public function destroy(Request $request, Lembur $lembur): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole(['super_admin', 'admin']), 403, 'Hanya Admin yang berwenang menghapus pengajuan lembur.');

        $nomor = $lembur->nomor_lembur;
        $this->overtimeService->deleteOvertime($lembur, $user);

        return back()->with('status', "Pengajuan lembur {$nomor} berhasil dihapus.");
    }

    /**
     * Show create overtime form (§8.2).
     * Atasan is strictly blocked from creating overtime (only employees submit overtime).
     */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->hasRole('ceo')) {
            return redirect()->route('gomsn.overtime.index')
                ->with('error', 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        if ($this->isAtasanUser($user) && ! $user->hasRole(['super_admin', 'admin', 'hrd'])) {
            return redirect()->route('gomsn.overtime.index')
                ->with('error', 'Sebagai Atasan, Anda tidak mengajukan lembur. Halaman ini digunakan untuk memeriksa dan menyetujui pengajuan lembur karyawan.');
        }

        return view('gomsn.overtime.create');
    }

    /**
     * Check if user attended on the selected date (§8.2).
     */
    public function checkAttendance(Request $request): JsonResponse
    {
        $tanggal = $request->query('tanggal');
        if (! $tanggal) {
            return response()->json([
                'has_attendance' => false,
                'message' => 'Tanggal belum dipilih',
                'subtext' => 'Pilih tanggal lembur yang valid',
            ]);
        }

        try {
            $date = Carbon::parse($tanggal)->toDateString();
        } catch (Exception) {
            return response()->json([
                'has_attendance' => false,
                'message' => 'Format tanggal tidak valid',
                'subtext' => 'Gunakan format tanggal YYYY-MM-DD',
            ]);
        }

        $user = $request->user();

        $attendance = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('date', $date)
            ->where(function ($q) {
                $q->whereIn('status', ['present', 'late'])
                  ->orWhereNotNull('clock_in_at');
            })
            ->first();

        if (! $attendance) {
            return response()->json([
                'has_attendance' => false,
                'message' => 'Belum ada data absensi',
                'subtext' => 'Silakan absen sebelum mengajukan lembur.',
            ]);
        }

        $clockIn = $attendance->clock_in_at ? Carbon::parse($attendance->clock_in_at)->format('H:i') : '-';
        $clockOut = $attendance->clock_out_at ? Carbon::parse($attendance->clock_out_at)->format('H:i') : 'Belum checkout';
        $statusLabel = match ($attendance->status) {
            'present' => 'Hadir / Tepat Waktu',
            'late' => 'Hadir (Terlambat ' . ($attendance->late_minutes ?? 0) . ' mnt)',
            default => 'Hadir'
        };

        return response()->json([
            'has_attendance' => true,
            'status' => $attendance->status,
            'status_label' => $statusLabel,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'message' => 'Absensi terverifikasi',
            'subtext' => "Ditemukan absensi pada tanggal ini (Masuk: {$clockIn} - Pulang: {$clockOut})",
        ]);
    }

    /**
     * Store overtime request (§8.2).
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasRole('ceo')) {
            abort(403, 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        if ($this->isAtasanUser($user) && ! $user->hasRole(['super_admin', 'admin', 'hrd'])) {
            return redirect()->route('gomsn.overtime.index')
                ->with('error', 'Atasan tidak diizinkan membuat pengajuan lembur.');
        }

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'jenis_lembur' => ['nullable', 'string', 'max:80'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i'],
            'alasan' => ['required', 'string', 'max:100'],
        ], [
            'alasan.max' => 'Alasan lembur maksimal 100 karakter.',
        ]);

        try {
            $lembur = $this->overtimeService->createOvertime(
                user: $user,
                tanggal: $validated['tanggal'],
                jamMulai: $validated['jam_mulai'],
                jamSelesai: $validated['jam_selesai'],
                alasan: $validated['alasan'],
                jenisLembur: $validated['jenis_lembur'] ?? 'Lembur Hari Kerja',
                requireAttendance: true
            );

            try {
                if ($lembur->atasan_id) {
                    $tanggalFmt = $lembur->tanggal ? \Carbon\Carbon::parse($lembur->tanggal)->translatedFormat('d F Y') : date('d/m/Y');
                    app(\App\Services\FcmService::class)->sendToUsers(
                        userIds: $lembur->atasan_id,
                        eventType: 'lembur',
                        title: 'Pengajuan Lembur Baru',
                        body: "{$user->name} mengajukan lembur ({$lembur->nomor_lembur}) untuk tanggal {$tanggalFmt}.",
                        deepLink: route('gomsn.overtime.index', ['user_id' => $user->id]),
                        extraData: ['reference_id' => $lembur->id, 'tag' => 'lembur-' . $lembur->id]
                    );
                }
            } catch (\Throwable) {}

            $successMsg = $lembur->status === 'approved_atasan'
                ? "Pengajuan lembur {$lembur->nomor_lembur} berhasil diajukan dan otomatis diteruskan ke Finance."
                : "Pengajuan lembur {$lembur->nomor_lembur} berhasil diajukan.";

            return redirect()->route('gomsn.overtime.index', $user->hasRole('hrd') ? ['view_mode' => 'saya'] : [])
                ->with('success', $successMsg);
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Supervisor approval (§8.2, AC-10).
     */
    public function approve(Request $request, Lembur $lembur): RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->hasRole('ceo')) {
            abort(403, 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        // HRD tidak melakukan approve lembur karyawan (wewenang atasan langsung)
        if ($user->hasRole('hrd') && ! $user->hasRole(['super_admin', 'admin'])) {
            abort(403, 'HRD tidak memiliki hak approval lembur karyawan. Persetujuan dilakukan oleh atasan langsung.');
        }

        if (! $user->can('gomsn.lembur.approve') && ! $user->hasRole(['super_admin', 'admin', 'atasan', 'atasan_teknik', 'atasan_noc', 'atasan_umum', 'manager_teknisi'])) {
            abort(403, 'Anda tidak memiliki hak otorisasi persetujuan lembur.');
        }

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $isSameDivision = $lembur->user && $lembur->user->division && $user->division && strtolower($lembur->user->division) === strtolower($user->division);
            $isDesignated = $lembur->atasan_id === $user->id;

            if (! $isSameDivision && ! $isDesignated) {
                abort(403, 'Pengajuan lembur ini berasal dari divisi yang berbeda.');
            }
        }

        try {
            $this->overtimeService->approveSupervisor($lembur, $user);

            $targetUrl = $this->determineRedirectWithHash($request, $lembur);

            return redirect()->to($targetUrl)
                ->with('success', "Lembur {$lembur->nomor_lembur} disetujui. Rekonsiliasi presensi: {$lembur->reconciliation_flag}.")
                ->with('target_lembur_id', $lembur->id);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Supervisor rejection (§8.2).
     */
    public function reject(Request $request, Lembur $lembur): RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->hasRole('ceo')) {
            abort(403, 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        // HRD tidak melakukan reject lembur karyawan (wewenang atasan langsung)
        if ($user->hasRole('hrd') && ! $user->hasRole(['super_admin', 'admin'])) {
            abort(403, 'HRD tidak memiliki hak penolakan lembur karyawan. Penolakan dilakukan oleh atasan langsung.');
        }

        if (! $user->can('gomsn.lembur.approve') && ! $user->hasRole(['super_admin', 'admin', 'atasan', 'atasan_teknik', 'atasan_noc', 'atasan_umum', 'manager_teknisi'])) {
            abort(403, 'Anda tidak memiliki hak otorisasi penolakan lembur.');
        }

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $isSameDivision = $lembur->user && $lembur->user->division && $user->division && strtolower($lembur->user->division) === strtolower($user->division);
            $isDesignated = $lembur->atasan_id === $user->id;

            if (! $isSameDivision && ! $isDesignated) {
                abort(403, 'Pengajuan lembur ini berasal dari divisi yang berbeda.');
            }
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->overtimeService->rejectSupervisor($lembur, $user, $validated['reason'] ?? null);

            $targetUrl = $this->determineRedirectWithHash($request, $lembur);

            return redirect()->to($targetUrl)
                ->with('success', "Pengajuan lembur {$lembur->nomor_lembur} telah ditolak.")
                ->with('target_lembur_id', $lembur->id);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Finance payment confirmation (§8.2).
     */
    public function pay(Request $request, Lembur $lembur): RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->hasRole('ceo')) {
            abort(403, 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        if (! $user->hasRole(['super_admin', 'finance'])) {
            return back()->with('error', 'Hanya bagian Finance yang berwenang mencatat pembayaran lembur.');
        }

        $validated = $request->validate([
            'payment_reference' => ['required', 'string', 'max:100'],
        ]);

        try {
            $this->overtimeService->payOvertime($lembur, $user, $validated['payment_reference']);

            $targetUrl = $this->determineRedirectWithHash($request, $lembur);

            return redirect()->to($targetUrl)
                ->with('success', "Lembur {$lembur->nomor_lembur} berhasil ditandai telah dibayar.")
                ->with('target_lembur_id', $lembur->id);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Determine redirect target so user stays on the specific overtime record without jumping to the top of page.
     */
    protected function determineRedirectWithHash(Request $request, Lembur $lembur): string
    {
        $prev = url()->previous();
        if ($prev && (str_contains($prev, '/lembur/' . $lembur->id) || str_contains($prev, '/overtime/' . $lembur->id))) {
            return route('gomsn.overtime.show', $lembur);
        }

        if (app()->environment('testing')) {
            return route('gomsn.overtime.index');
        }

        if ($prev && str_contains($prev, '/overtime')) {
            $cleanPrev = preg_replace('/#.*$/', '', $prev);
            return $cleanPrev . '#lembur-' . $lembur->id;
        }

        return route('gomsn.overtime.index') . '#lembur-' . $lembur->id;
    }

    /**
     * Toggle payment status for an employee's overtime in a specific month/year.
     * Allowed for HRD, Finance, and Super Admin.
     */
    public function togglePayment(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        if ($user && $user->hasRole('ceo')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Akun CEO hanya memiliki akses monitoring lembur.'], 403);
            }
            abort(403, 'Akun CEO hanya memiliki akses monitoring lembur.');
        }

        if (! $user->hasRole(['hrd', 'super_admin', 'admin', 'finance'])) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Anda tidak memiliki hak otorisasi untuk mengubah status pembayaran lembur.'], 403);
            }
            abort(403, 'Anda tidak memiliki hak otorisasi untuk mengubah status pembayaran lembur.');
        }

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'bulan' => ['nullable'],
            'tahun' => ['nullable', 'integer'],
            'target_status' => ['required', 'in:paid,unpaid'],
        ]);

        $targetUserId = (int) $validated['user_id'];
        $rawBulan = $validated['bulan'] ?? null;
        $tahun = (int) ($validated['tahun'] ?: Carbon::now()->year);
        $targetStatus = $validated['target_status'];

        $query = Lembur::query()->where('user_id', $targetUserId);

        if ($rawBulan && $rawBulan !== 'unprocessed' && $rawBulan !== 'pending') {
            $query->whereMonth('tanggal', (int) $rawBulan)->whereYear('tanggal', $tahun);
        } else {
            $query->whereYear('tanggal', $tahun);
        }

        $karyawan = \App\Models\User::find($targetUserId);
        $nama = $karyawan ? $karyawan->name : 'Karyawan';

        if ($targetStatus === 'paid') {
            $updated = (clone $query)
                ->whereIn('status', ['approved', 'approved_atasan'])
                ->update([
                    'status' => 'paid',
                    'paid_at' => Carbon::now(),
                    'paid_by' => $user->id,
                    'payment_reference' => 'PAY-HRD-' . Carbon::now()->format('Ymd') . '-' . rand(1000, 9999),
                ]);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'is_paid' => true,
                    'message' => "Status lembur {$nama} berhasil ditandai Dibayar.",
                ]);
            }

            return back()->with('status', "Status lembur {$nama} berhasil ditandai Dibayar.");
        } else {
            $updated = (clone $query)
                ->where('status', 'paid')
                ->update([
                    'status' => 'approved_atasan',
                    'paid_at' => null,
                    'paid_by' => null,
                    'payment_reference' => null,
                ]);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'is_paid' => false,
                    'message' => "Status lembur {$nama} diubah menjadi Belum Dibayar.",
                ]);
            }

            return back()->with('status', "Status lembur {$nama} diubah menjadi Belum Dibayar.");
        }
    }
}

