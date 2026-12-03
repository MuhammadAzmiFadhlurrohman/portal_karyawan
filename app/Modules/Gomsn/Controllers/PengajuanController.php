<?php

namespace App\Modules\Gomsn\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MasterMaterial;
use App\Models\Pengajuan;
use App\Models\User;
use App\Modules\Gomsn\Services\PengajuanService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PengajuanController extends Controller
{
    public function __construct(
        protected PengajuanService $pengajuanService,
    ) {}

    /**
     * Check if user has Atasan privileges.
     */
    public function isAtasanUser(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole('hrd') && ! $user->hasRole(['super_admin', 'admin', 'atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi'])) {
            return false;
        }

        return $user->can('gomsn.pengajuan.approve_atasan')
            || $user->hasRole(['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi', 'super_admin', 'admin']);
    }

    /**
     * Check if requester skips Atasan approval and forwards directly to Finance.
     * Includes Atasan/Managers and HRD.
     */
    public function shouldSubmitDirectToFinance(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->isAtasanUser($user)
            || $user->hasRole('hrd')
            || str_contains(strtolower((string) ($user->division ?? '')), 'hrd');
    }

    /**
     * Check if user has Finance privileges.
     */
    public function isFinanceUser(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('gomsn.pengajuan.approve_finance')
            || $user->hasRole(['finance', 'super_admin', 'admin']);
    }

    /**
     * Display list of pengajuan dana & barang (§8.1).
     * For Atasan: represents "Pengajuan Saya" (their own submissions).
     * For Finance: represents submissions approved by Atasan, ready for disbursement / stock release.
     */
    public function index(Request $request): View|StreamedResponse
    {
        $user = $request->user();
        $isAtasan = $this->isAtasanUser($user);
        $isFinance = $this->isFinanceUser($user);
        $isSuperAdmin = $user->hasRole(['super_admin', 'admin', 'ceo']);

        $query = Pengajuan::query()->with(['user', 'details.material', 'approvals.approver', 'atasan']);

        // Tab selection: 'my' (Pengajuan Saya) vs 'all' (Semua Pengajuan)
        // Default untuk menu sidebar "Pengajuan Saya" adalah menampilkan pengajuan milik sendiri ('my')
        $tab = $request->input('tab', 'my');

        if ($isAtasan && ! $isSuperAdmin && ! $isFinance) {
            // Atasan view for this page is strictly "Pengajuan Saya" (mandiri)
            $query->where('user_id', $user->id);
            $tab = 'my';
        } elseif ($isFinance && ! $isSuperAdmin) {
            // Finance view is strictly for submissions approved by Atasan, ready for disbursement / stock release.
            // Finance tidak membuat pengajuan untuk dirinya sendiri.
            // PENTING: Pengajuan yang DITOLAK ATASAN TIDAK BOLEH MUNCUL di daftar Finance.
            $query->where(function ($q) {
                $q->whereIn('status', ['menunggu_finance', 'dicairkan', 'menunggu_bukti', 'selesai'])
                  ->orWhere(function ($sub) {
                      $sub->where('status', 'ditolak')
                          ->whereHas('approvals', function ($qa) {
                              $qa->where('stage', 'finance')->where('action', 'rejected');
                          });
                  });
            })->whereDoesntHave('approvals', function ($qa) {
                $qa->where('stage', 'atasan')->where('action', 'rejected');
            });
            $tab = 'finance';
        } elseif (! $isSuperAdmin) {
            // Karyawan biasa
            $query->where('user_id', $user->id);
            $tab = 'my';
        } else {
            // Super Admin / Executive
            if ($user->hasRole('ceo')) {
                $tab = 'all';
            } elseif ($tab === 'all') {
                // Tampilkan semua pengajuan
            } else {
                $tab = 'my';
                $query->where('user_id', $user->id);
            }
        }

        // Search filter (ID / Nomor / Username / Nama / Jenis / Keperluan)
        $search = trim($request->input('search', $request->input('q', '')));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('nomor_pengajuan', 'like', "%{$search}%")
                    ->orWhere('jenis', 'like', "%{$search}%")
                    ->orWhere('keperluan', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('employee_code', 'like', "%{$search}%");
                    });
            });
        }

        // Division filter
        if ($request->filled('divisi')) {
            $divisi = $request->input('divisi');
            $query->whereHas('user', function ($q) use ($divisi) {
                $q->where('division', $divisi);
            });
        }

        // Month & Year filter (default: bulan ini dan tahun ini jika parameter belum diset)
        $hasMonthParam = $request->has('bulan') || $request->has('month');
        $rawMonth = $request->input('bulan', $request->input('month'));
        $selectedMonth = ! $hasMonthParam ? (int) date('n') : ($rawMonth === '' || $rawMonth === 'all' || $rawMonth === null ? '' : (int) $rawMonth);

        if ($selectedMonth !== '') {
            $query->whereMonth('created_at', (int) $selectedMonth);
            if (! $hasMonthParam) {
                $request->merge(['bulan' => $selectedMonth]);
            }
        }

        $hasYearParam = $request->has('tahun') || $request->has('year');
        $rawYear = $request->input('tahun', $request->input('year'));
        $selectedYear = ! $hasYearParam ? (int) date('Y') : ($rawYear === '' || $rawYear === 'all' || $rawYear === null ? '' : (int) $rawYear);

        if ($selectedYear !== '') {
            $query->whereYear('created_at', (int) $selectedYear);
            if (! $hasYearParam) {
                $request->merge(['tahun' => $selectedYear]);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('jenis')) {
            $query->where('jenis', strtoupper($request->input('jenis')));
        }

        // Excel / CSV Export handler (hanya pengajuan yang sudah disetujui)
        if (in_array($request->input('export'), ['excel', 'csv', '1'], true)) {
            if (! $isSuperAdmin && ! $isFinance && ! $isAtasan) {
                abort(403, 'Aksi export tidak diizinkan untuk role karyawan.');
            }
            $exportQuery = (clone $query)->orderBy('created_at', 'desc');
            if (! $request->filled('status')) {
                $exportQuery->whereIn('status', ['disetujui', 'menunggu_finance', 'menunggu_executive', 'dicairkan', 'ditransfer', 'menunggu_bukti', 'terealisasi', 'selesai']);
            }
            $exportItems = $exportQuery->get();
            return $this->streamExcelExport($exportItems, 'Data_Pengajuan_Karyawan');
        }

        // Calculate metrics for Finance dashboard
        $financeMetrics = [
            'total' => (clone $query)->count(),
            'approved' => (clone $query)->whereIn('status', ['dicairkan', 'menunggu_bukti', 'selesai'])->count(),
            'rejected' => (clone $query)->where('status', 'ditolak')->count(),
            'pending' => (clone $query)->whereIn('status', ['menunggu_finance', 'menunggu_atasan', 'menunggu_executive'])->count(),
            'total_dana' => (clone $query)->whereIn('status', ['dicairkan', 'menunggu_bukti', 'selesai'])->sum('nominal_total'),
        ];

        $divisions = $this->getAvailableDivisions();
        $bulanNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        // Hitung statistik pengajuan per karyawan (khusus mode monitoring CEO dalam bentuk kartu)
        $employeeStats = [];
        if ($user->hasRole('ceo')) {
            $allPengajuans = (clone $query)->with('user')->get();
            $groupedByEmployee = $allPengajuans->groupBy('user_id');

            foreach ($groupedByEmployee as $empUserId => $submissions) {
                $employeeUser = $submissions->first()->user;
                if (! $employeeUser) {
                    continue;
                }

                $approvedItems = $submissions->whereIn('status', ['disetujui', 'menunggu_finance', 'dicairkan', 'menunggu_bukti', 'selesai']);
                $pendingItems = $submissions->whereIn('status', ['menunggu_atasan', 'menunggu_executive']);
                $rejectedItems = $submissions->where('status', 'ditolak');

                $employeeStats[] = [
                    'user' => $employeeUser,
                    'total_count' => $submissions->count(),
                    'approved_count' => $approvedItems->count(),
                    'pending_count' => $pendingItems->count(),
                    'rejected_count' => $rejectedItems->count(),
                    'total_nominal' => (float) $submissions->sum('nominal_total'),
                    'nominal_approved' => (float) $approvedItems->sum('nominal_total'),
                    'dana_count' => $submissions->where('jenis', 'DANA')->count(),
                    'beli_count' => $submissions->where('jenis', 'BELI')->count(),
                    'stok_count' => $submissions->where('jenis', 'STOK')->count(),
                    'latest_date' => $submissions->max('created_at'),
                ];
            }

            usort($employeeStats, function ($a, $b) {
                if ($b['total_nominal'] !== $a['total_nominal']) {
                    return $b['total_nominal'] <=> $a['total_nominal'];
                }
                return $b['total_count'] <=> $a['total_count'];
            });
        }

        // Jika filter bulan atau status aktif, tampilkan semua hasil yang relevan tanpa terpotong paginasi 15
        $perPage = ($selectedMonth !== '' || $request->filled('status')) ? 500 : 15;
        $pengajuanList = $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();
        $hasOverdue = $this->pengajuanService->hasOverdueRealization($user);

        $pendingApprovalsCount = 0;
        if ($isAtasan) {
            $pQuery = Pengajuan::where('status', 'menunggu_atasan')->where('user_id', '!=', $user->id);
            if (! $user->hasRole(['super_admin', 'admin'])) {
                $pQuery->where('atasan_id', $user->id);
            }
            $pendingApprovalsCount = $pQuery->count();
        }

        return view('gomsn.pengajuan.index', compact(
            'pengajuanList',
            'hasOverdue',
            'isAtasan',
            'isFinance',
            'isSuperAdmin',
            'tab',
            'pendingApprovalsCount',
            'financeMetrics',
            'divisions',
            'selectedMonth',
            'selectedYear',
            'employeeStats',
            'bulanNames'
        ));
    }

    /**
     * Halaman khusus Atasan untuk menyetujui pengajuan dari karyawan bawahan (§8.1).
     * Hanya menampilkan pengajuan yang ditujukan kepada atasan yang sedang login.
     */
    public function approvals(Request $request): View|StreamedResponse
    {
        $user = $request->user();
        if (! $this->isAtasanUser($user)) {
            abort(403, 'Akses terbatas hanya untuk Atasan yang berwenang menyetujui pengajuan.');
        }

        $baseQuery = Pengajuan::where('user_id', '!=', $user->id);
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $baseQuery->where('atasan_id', $user->id);
        }

        // Metrics KPI sesuai Mockup
        $totalCount = (clone $baseQuery)->count();

        $approvedQuery = (clone $baseQuery)->whereHas('approvals', function ($q) {
            $q->where('stage', 'atasan')->where('action', 'approved');
        });
        $approvedCount = $approvedQuery->count();

        $rejectedQuery = (clone $baseQuery)->where('status', 'ditolak')->whereHas('approvals', function ($q) {
            $q->where('stage', 'atasan')->where('action', 'rejected');
        });
        $rejectedCount = $rejectedQuery->count();

        $pendingCount = (clone $baseQuery)->where('status', 'menunggu_atasan')->count();
        $totalDana = (clone $approvedQuery)->where('jenis', '!=', 'STOK')->sum('nominal_total');

        // Query untuk tabel pengajuan karyawan
        $query = (clone $baseQuery)->with(['user', 'details.material', 'approvals.approver']);

        // Search: Cari ID / Username / Jenis
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $cleanId = ltrim($search, '#');
            $query->where(function ($q) use ($search, $cleanId) {
                if (is_numeric($cleanId)) {
                    $q->where('id', (int) $cleanId);
                }
                $q->orWhere('nomor_pengajuan', 'like', "%{$search}%")
                  ->orWhere('jenis', 'like', "%{$search}%")
                  ->orWhere('keperluan', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                         ->orWhere('username', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('jenis')) {
            $query->where('jenis', strtoupper($request->input('jenis')));
        }

        if ($request->filled('divisi')) {
            $divisi = $request->input('divisi');
            $query->whereHas('user', function ($q) use ($divisi) {
                $q->where('division', $divisi);
            });
        }

        // Month & Year filter (default: bulan ini dan tahun ini jika parameter belum diset)
        $hasMonthParam = $request->has('month') || $request->has('bulan');
        $rawMonth = $request->input('month', $request->input('bulan'));
        $selectedMonth = ! $hasMonthParam ? (int) date('n') : ($rawMonth === '' || $rawMonth === 'all' || $rawMonth === null ? '' : (int) $rawMonth);

        if ($selectedMonth !== '') {
            $query->whereMonth('created_at', (int) $selectedMonth);
            if (! $hasMonthParam) {
                $request->merge(['month' => $selectedMonth]);
            }
        }

        $hasYearParam = $request->has('year') || $request->has('tahun');
        $rawYear = $request->input('year', $request->input('tahun'));
        $selectedYear = ! $hasYearParam ? (int) date('Y') : ($rawYear === '' || $rawYear === 'all' || $rawYear === null ? '' : (int) $rawYear);

        if ($selectedYear !== '') {
            $query->whereYear('created_at', (int) $selectedYear);
            if (! $hasYearParam) {
                $request->merge(['year' => $selectedYear]);
            }
        }

        $statusFilter = $request->input('status', 'all');
        if ($statusFilter && $statusFilter !== 'all') {
            if ($statusFilter === 'menunggu_atasan') {
                $query->where('status', 'menunggu_atasan');
            } elseif ($statusFilter === 'approved') {
                $query->whereIn('status', ['menunggu_finance', 'menunggu_executive', 'dicairkan', 'menunggu_bukti', 'selesai']);
            } elseif ($statusFilter === 'ditolak') {
                $query->where('status', 'ditolak');
            } else {
                $query->where('status', $statusFilter);
            }
        }

        if (in_array($request->input('export'), ['excel', 'csv', '1'], true)) {
            $exportQuery = (clone $query)->orderBy('created_at', 'desc');
            if ($statusFilter === 'all' || ! $statusFilter) {
                $exportQuery->whereIn('status', ['disetujui', 'menunggu_finance', 'menunggu_executive', 'dicairkan', 'ditransfer', 'menunggu_bukti', 'terealisasi', 'selesai']);
            }
            $exportItems = $exportQuery->get();
            return $this->streamExcelExport($exportItems, 'Persetujuan_Pengajuan_Karyawan');
        }

        $divisions = $this->getAvailableDivisions();
        // Jika filter bulan atau status aktif, tampilkan semua hasil yang relevan tanpa terpotong paginasi 15
        $perPage = ($selectedMonth !== '' || $request->filled('status')) ? 500 : 15;
        $pengajuanList = $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();

        return view('gomsn.pengajuan.approvals', compact(
            'pengajuanList',
            'statusFilter',
            'totalCount',
            'pendingCount',
            'approvedCount',
            'rejectedCount',
            'totalDana',
            'divisions',
            'selectedMonth',
            'selectedYear'
        ));
    }

    /**
     * Get distinct divisions list for filter dropdown.
     */
    protected function getAvailableDivisions()
    {
        $dbDivisions = User::whereNotNull('division')
            ->where('division', '!=', '')
            ->distinct()
            ->orderBy('division')
            ->pluck('division')
            ->toArray();

        $defaults = ['NOC', 'Teknik', 'Umum', 'Finance & Akuntansi', 'HRD & Human Capital'];

        return collect(array_unique(array_merge($defaults, $dbDivisions)))->sort()->values();
    }

    /**
     * Stream Excel (.xls) export for Pengajuan Karyawan.
     */
    protected function streamExcelExport($exportItems, string $filenamePrefix = 'Data_Pengajuan_Karyawan'): StreamedResponse
    {
        $filename = $filenamePrefix . '_' . date('Ymd_His') . '.xls';
        $headers = [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ];

        $callback = function () use ($exportItems) {
            echo "\xEF\xBB\xBF";
            echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
            echo '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>';
            echo '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:12px;">';
            echo '<thead><tr style="background-color:#155E63;color:#ffffff;font-weight:bold;">';
            echo '<th>No</th>';
            echo '<th>ID Pengajuan</th>';
            echo '<th>Nomor Pengajuan</th>';
            echo '<th>Tanggal Pengajuan</th>';
            echo '<th>Nama Karyawan</th>';
            echo '<th>Divisi</th>';
            echo '<th>Jenis Pengajuan</th>';
            echo '<th>Keperluan</th>';
            echo '<th>Status</th>';
            echo '<th>Total Nominal (Rp)</th>';
            echo '</tr></thead><tbody>';

            $totalSum = 0;
            foreach ($exportItems as $idx => $item) {
                $nominal = (float) ($item->total_nominal ?? $item->nominal_total ?? 0);
                if ($item->jenis !== 'STOK') {
                    $totalSum += $nominal;
                }
                echo '<tr>';
                echo '<td align="center">' . ($idx + 1) . '</td>';
                echo '<td align="center">#' . $item->id . '</td>';
                echo '<td>' . e($item->nomor_pengajuan) . '</td>';
                echo '<td>' . $item->created_at->format('d/m/Y H:i') . '</td>';
                echo '<td>' . e($item->user?->name ?? '-') . '</td>';
                echo '<td>' . e($item->user?->division ?? '-') . '</td>';
                echo '<td align="center">' . e($item->jenis) . '</td>';
                echo '<td>' . e($item->keperluan ?? '-') . '</td>';
                echo '<td>' . e(strtoupper(str_replace('_', ' ', $item->status))) . '</td>';
                echo '<td align="right">' . number_format($nominal, 0, ',', '.') . '</td>';
                echo '</tr>';
            }

            echo '<tr style="background-color:#F1F5F9;font-weight:bold;">';
            echo '<td colspan="9" align="right">TOTAL NOMINAL</td>';
            echo '<td align="right">Rp ' . number_format($totalSum, 0, ',', '.') . '</td>';
            echo '</tr>';
            echo '</tbody></table></body></html>';
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Show pengajuan creation form.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole('ceo')) {
            return redirect()->route('gomsn.pengajuan.index', ['tab' => 'all'])
                ->with('error', 'Akun CEO hanya memiliki akses monitoring pengajuan.');
        }

        // Finance tidak membuat pengajuan untuk dirinya sendiri
        if ($this->isFinanceUser($user) && ! $user->hasRole(['super_admin', 'admin'])) {
            return redirect()->route('gomsn.pengajuan.index')
                ->with('error', 'Akun Finance bertugas memproses pencairan dan pengeluaran stok, tidak dapat membuat pengajuan untuk dirinya sendiri.');
        }

        $isAtasan = $this->isAtasanUser($user);
        $directToFinance = $this->shouldSubmitDirectToFinance($user);
        $hasOverdue = $this->pengajuanService->hasOverdueRealization($user);
        $materials = MasterMaterial::where('is_active', true)->orderBy('nama')->get();
        
        $atasanRoles = ['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi'];
        $excludedRoles = ['ceo', 'finance', 'hrd', 'super_admin', 'admin'];

        $atasans = \App\Models\User::where('is_active', true)
            ->where('id', '!=', $user->id)
            ->whereHas('roles', function ($q) use ($atasanRoles) {
                $q->whereIn('name', $atasanRoles);
            })
            ->whereDoesntHave('roles', function ($q) use ($excludedRoles) {
                $q->whereIn('name', $excludedRoles);
            })
            ->orderBy('name')
            ->get();

        $employees = \App\Models\User::where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('gomsn.pengajuan.create', compact('hasOverdue', 'materials', 'atasans', 'employees', 'isAtasan', 'directToFinance'));
    }

    /**
     * Store draft pengajuan with items (§8.1).
     * Supports: DANA (Kasbon), BELI (Pengadaan), STOK (Gudang/Inventaris), PERMINTAAN (Barang)
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole('ceo')) {
            return redirect()->route('gomsn.pengajuan.index', ['tab' => 'all'])
                ->with('error', 'Akun CEO hanya memiliki akses monitoring pengajuan.');
        }

        // Finance tidak membuat pengajuan untuk dirinya sendiri
        if ($this->isFinanceUser($user) && ! $user->hasRole(['super_admin', 'admin'])) {
            return redirect()->route('gomsn.pengajuan.index')
                ->with('error', 'Akun Finance bertugas memproses pencairan dan pengeluaran stok, tidak dapat membuat pengajuan untuk dirinya sendiri.');
        }

        $validated = $request->validate([
            'jenis' => ['required', 'string', 'in:DANA,BELI,STOK,PERMINTAAN,BARANG,dana,beli,stok,permintaan,barang'],
            'judul' => ['nullable', 'string', 'max:200'],
            'keperluan' => ['nullable', 'string'],
            'keterangan' => ['nullable', 'string'],
            'atasan_id' => ['nullable', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.master_material_id' => ['nullable', 'integer', 'exists:master_materials,id'],
            'items.*.nama_barang' => ['nullable', 'string', 'max:255'],
            'items.*.deskripsi' => ['nullable', 'string', 'max:255'],
            'items.*.keperluan_dana' => ['nullable', 'string', 'max:255'],
            'items.*.keperluan_lainnya' => ['nullable', 'string', 'max:255'],
            'items.*.jumlah' => ['nullable', 'integer', 'min:1'],
            'items.*.jumlah_dana' => ['nullable', 'numeric', 'min:0'],
            'items.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'items.*.personel' => ['nullable', 'array'],
        ]);

        $rawJenis = strtoupper($validated['jenis']);
        if ($rawJenis === 'BARANG') {
            $rawJenis = 'STOK';
        }
        $keperluan = $validated['keterangan'] ?? $validated['keperluan'] ?? $validated['judul'] ?? 'Pengajuan Operasional';

        // Cegah duplikasi data akibat klik berulang (double-submit dalam 8 detik terakhir)
        $recentDuplicate = Pengajuan::where('user_id', $user->id)
            ->where('jenis', $rawJenis)
            ->where('keperluan', $keperluan)
            ->where('created_at', '>=', now()->subSeconds(8))
            ->latest('id')
            ->first();

        if ($recentDuplicate) {
            $directToFinance = $this->shouldSubmitDirectToFinance($user);
            $dupMsg = $directToFinance
                ? "Pengajuan {$recentDuplicate->nomor_pengajuan} ({$recentDuplicate->jenis}) berhasil dibuat dan otomatis langsung diteruskan ke Finance."
                : "Pengajuan {$recentDuplicate->nomor_pengajuan} ({$recentDuplicate->jenis}) berhasil diajukan ke Atasan.";

            return redirect()->route('gomsn.pengajuan.index')->with('success', $dupMsg);
        }

        // Normalize items according to Jenis
        $normalizedItems = $this->normalizeItems($rawJenis, $validated['items']);

        try {
            $pengajuan = $this->pengajuanService->createPengajuan(
                user: $request->user(),
                data: [
                    'jenis' => $rawJenis,
                    'judul' => $keperluan,
                    'keperluan' => $keperluan,
                    'atasan_id' => ! empty($validated['atasan_id']) ? (int) $validated['atasan_id'] : null,
                ],
                items: $normalizedItems
            );

            // If user is Atasan or HRD, automatically submitted directly to Finance (tidak ke atasan lain)
            $directToFinance = $this->shouldSubmitDirectToFinance($request->user());
            try {
                $this->pengajuanService->submitPengajuan($pengajuan, $request->user(), directToFinance: $directToFinance);
                $successMsg = $directToFinance
                    ? "Pengajuan {$pengajuan->nomor_pengajuan} ({$pengajuan->jenis}) berhasil dibuat dan otomatis langsung diteruskan ke Finance."
                    : "Pengajuan {$pengajuan->nomor_pengajuan} ({$pengajuan->jenis}) berhasil diajukan ke Atasan.";
                return redirect()->route('gomsn.pengajuan.index')->with('success', $successMsg);
            } catch (Exception $e) {
                return redirect()->route('gomsn.pengajuan.index')->with('success', "Draft pengajuan {$pengajuan->nomor_pengajuan} ({$pengajuan->jenis}) berhasil dibuat.");
            }
        } catch (Exception $e) {
            return back()->withInput()->withErrors(['pengajuan' => $e->getMessage()]);
        }
    }

    /**
     * Resolve current Atasan and Finance approval stage states + latest notes.
     *
     * @return array{atasan_status: string, finance_status: string, atasan_notes: ?string, finance_notes: ?string}
     */
    protected function resolveApprovalStageStates(Pengajuan $pengajuan): array
    {
        $approvals = $pengajuan->relationLoaded('approvals')
            ? $pengajuan->approvals
            : $pengajuan->approvals()->get();

        $atasanApp = $approvals->where('stage', 'atasan')->last();
        $financeApp = $approvals->where('stage', 'finance')->last();

        if ($atasanApp) {
            $atasanStatus = $atasanApp->action === 'rejected' ? 'rejected' : 'approved';
        } elseif (in_array($pengajuan->status, ['menunggu_finance', 'menunggu_executive', 'dicairkan', 'menunggu_bukti', 'selesai'], true)) {
            $atasanStatus = 'approved';
        } elseif ($pengajuan->status === 'ditolak') {
            $atasanStatus = 'rejected';
        } else {
            $atasanStatus = 'pending';
        }

        if ($financeApp) {
            $financeStatus = $financeApp->action === 'rejected' ? 'rejected' : 'approved';
        } elseif (in_array($pengajuan->status, ['dicairkan', 'menunggu_bukti', 'selesai'], true)) {
            $financeStatus = 'approved';
        } else {
            $financeStatus = 'pending';
        }

        return [
            'atasan_status' => $atasanStatus,
            'finance_status' => $financeStatus,
            'atasan_notes' => $atasanApp?->notes,
            'finance_notes' => $financeApp?->notes,
        ];
    }

    /**
     * Show form to edit an existing pengajuan (§8.1).
     * Admin/Super Admin can edit any submission at any stage; owner can edit before approved.
     */
    public function edit(Request $request, Pengajuan $pengajuan): View|RedirectResponse
    {
        $user = $request->user();
        $isAdminActor = $user->hasRole(['super_admin', 'admin']);

        // Check ownership
        if ($pengajuan->user_id !== $user->id && ! $isAdminActor) {
            abort(403, 'Hanya pemohon yang dapat mengedit pengajuan ini.');
        }

        // Check if already approved by atasan or finance (non-admin locked)
        $hasApproved = $pengajuan->approvals()->where('action', 'approved')->exists();
        if (! $isAdminActor && ($hasApproved || ! in_array($pengajuan->status, ['draft', 'menunggu_atasan'], true))) {
            return redirect()->route('gomsn.pengajuan.index')
                ->with('error', 'Pengajuan tidak dapat diedit karena sudah disetujui oleh Atasan/Finance atau sedang diproses.');
        }

        $pengajuanOwner = $pengajuan->user;
        $isAtasan = $pengajuanOwner && $pengajuanOwner->id !== $user->id
            ? $this->isAtasanUser($pengajuanOwner)
            : (! $isAdminActor && $this->isAtasanUser($user));
        $directToFinance = $pengajuanOwner && $pengajuanOwner->id !== $user->id
            ? $this->shouldSubmitDirectToFinance($pengajuanOwner)
            : (! $isAdminActor && $this->shouldSubmitDirectToFinance($user));
        $hasOverdue = $this->pengajuanService->hasOverdueRealization($user);
        $materials = MasterMaterial::where('is_active', true)->orderBy('nama')->get();

        $atasanRoles = ['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi'];
        $excludedRoles = ['ceo', 'finance', 'hrd', 'super_admin', 'admin'];

        $atasans = \App\Models\User::where('is_active', true)
            ->where('id', '!=', $pengajuan->user_id)
            ->whereHas('roles', function ($q) use ($atasanRoles) {
                $q->whereIn('name', $atasanRoles);
            })
            ->whereDoesntHave('roles', function ($q) use ($excludedRoles) {
                $q->whereIn('name', $excludedRoles);
            })
            ->orderBy('name')
            ->get();

        $employees = \App\Models\User::where('is_active', true)
            ->orderBy('name')
            ->get();

        // Prepare existing items formatted for Alpine.js
        $pengajuan->load(['details.material', 'approvals', 'user']);
        $stageStates = $this->resolveApprovalStageStates($pengajuan);
        $initialItems = [];
        $standardKeperluan = [
            'Bensin Motor', 'Bensin Mobil', 'Tol & Parkir',
            'Konsumsi Lapangan', 'Penginapan / Hotel Dinas',
            'Transportasi Umum / Tiket', 'Pembelian Material Cito'
        ];

        foreach ($pengajuan->details as $detail) {
            $desc = $detail->deskripsi ?? '';
            $personel = [];
            if (preg_match('/\[Personel:\s*(.*?)\]/', $desc, $m)) {
                $personel = array_map('trim', explode(',', $m[1]));
                $desc = trim(preg_replace('/\[Personel:\s*.*?\]/', '', $desc));
            }

            if (in_array($desc, $standardKeperluan, true)) {
                $kDana = $desc;
                $kLainnya = '';
            } else {
                $kDana = 'Lainnya';
                $kLainnya = $desc;
            }

            $initialItems[] = [
                'nama_barang' => $detail->deskripsi ?? '',
                'jumlah' => $detail->jumlah ?? 1,
                'harga_satuan' => (float) ($detail->harga_satuan ?? 0),
                'master_material_id' => $detail->master_material_id ? (string) $detail->master_material_id : '',
                'satuan' => $detail->material?->satuan ?? '',
                'keperluan_dana' => $kDana,
                'keperluan_lainnya' => $kLainnya,
                'jumlah_dana' => (float) ($detail->harga_satuan > 0 ? $detail->harga_satuan : $detail->subtotal),
                'personel' => $personel,
            ];
        }

        if (empty($initialItems)) {
            $initialItems[] = [
                'nama_barang' => '',
                'jumlah' => 1,
                'harga_satuan' => 0,
                'master_material_id' => '',
                'satuan' => '',
                'keperluan_dana' => 'Bensin Motor',
                'keperluan_lainnya' => '',
                'jumlah_dana' => 0,
                'personel' => [],
            ];
        }

        return view('gomsn.pengajuan.edit', compact(
            'pengajuan',
            'hasOverdue',
            'materials',
            'atasans',
            'employees',
            'isAtasan',
            'directToFinance',
            'isAdminActor',
            'stageStates',
            'initialItems'
        ));
    }

    /**
     * Update existing pengajuan (§8.1).
     * Admin / Super Admin can update anytime including Atasan & Finance status.
     */
    public function update(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();
        $isAdminActor = $user->hasRole(['super_admin', 'admin']);

        if ($pengajuan->user_id !== $user->id && ! $isAdminActor) {
            abort(403, 'Hanya pemohon yang dapat mengedit pengajuan ini.');
        }

        $hasApproved = $pengajuan->approvals()->where('action', 'approved')->exists();
        if (! $isAdminActor && ($hasApproved || ! in_array($pengajuan->status, ['draft', 'menunggu_atasan'], true))) {
            return redirect()->route('gomsn.pengajuan.index')
                ->with('error', 'Pengajuan tidak dapat diedit karena sudah disetujui oleh Atasan/Finance atau sedang diproses.');
        }

        $validated = $request->validate([
            'jenis' => ['required', 'string', 'in:DANA,BELI,STOK,PERMINTAAN,BARANG,dana,beli,stok,permintaan,barang'],
            'judul' => ['nullable', 'string', 'max:200'],
            'keperluan' => ['nullable', 'string'],
            'keterangan' => ['nullable', 'string'],
            'atasan_id' => ['nullable', 'integer', 'exists:users,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.master_material_id' => ['nullable', 'integer', 'exists:master_materials,id'],
            'items.*.nama_barang' => ['nullable', 'string', 'max:255'],
            'items.*.deskripsi' => ['nullable', 'string', 'max:255'],
            'items.*.keperluan_dana' => ['nullable', 'string', 'max:255'],
            'items.*.keperluan_lainnya' => ['nullable', 'string', 'max:255'],
            'items.*.jumlah' => ['nullable', 'integer', 'min:1'],
            'items.*.jumlah_dana' => ['nullable', 'numeric', 'min:0'],
            'items.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'items.*.personel' => ['nullable', 'array'],
            'admin_atasan_status' => ['nullable', 'string', 'in:pending,approved,rejected'],
            'admin_atasan_notes' => ['nullable', 'string', 'max:500'],
            'admin_finance_status' => ['nullable', 'string', 'in:pending,approved,rejected'],
            'admin_finance_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $rawJenis = strtoupper($validated['jenis']);
        if ($rawJenis === 'BARANG') {
            $rawJenis = 'STOK';
        }
        $keperluan = $validated['keterangan'] ?? $validated['keperluan'] ?? $validated['judul'] ?? 'Pengajuan Operasional';

        $normalizedItems = $this->normalizeItems($rawJenis, $validated['items']);

        $updatePayload = [
            'jenis' => $rawJenis,
            'judul' => $keperluan,
            'keperluan' => $keperluan,
            'atasan_id' => ! empty($validated['atasan_id']) ? (int) $validated['atasan_id'] : null,
        ];

        if ($isAdminActor && (isset($validated['admin_atasan_status']) || isset($validated['admin_finance_status']))) {
            $updatePayload['admin_atasan_status'] = $validated['admin_atasan_status'] ?? 'pending';
            $updatePayload['admin_atasan_notes'] = $validated['admin_atasan_notes'] ?? null;
            $updatePayload['admin_finance_status'] = $validated['admin_finance_status'] ?? 'pending';
            $updatePayload['admin_finance_notes'] = $validated['admin_finance_notes'] ?? null;
        }

        try {
            $this->pengajuanService->updatePengajuan(
                pengajuan: $pengajuan,
                user: $user,
                data: $updatePayload,
                items: $normalizedItems
            );

            $redirectRoute = $isAdminActor && $pengajuan->user_id !== $user->id
                ? route('gomsn.pengajuan.show', $pengajuan->id)
                : route('gomsn.pengajuan.index');

            return redirect()->to($redirectRoute)
                ->with('success', "Pengajuan {$pengajuan->nomor_pengajuan} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->withInput()->withErrors(['pengajuan' => $e->getMessage()]);
        }
    }

    /**
     * Update Atasan & Finance approval statuses directly (Admin / Super Admin only).
     */
    public function updateAdminStatuses(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole(['super_admin', 'admin']), 403, 'Hanya Admin yang dapat mengubah status Atasan & Finance.');

        $validated = $request->validate([
            'atasan_status' => ['required', 'string', 'in:pending,approved,rejected'],
            'atasan_notes' => ['nullable', 'string', 'max:500'],
            'finance_status' => ['required', 'string', 'in:pending,approved,rejected'],
            'finance_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->pengajuanService->applyAdminApprovalStatuses(
                pengajuan: $pengajuan,
                admin: $user,
                atasanStatus: $validated['atasan_status'],
                financeStatus: $validated['finance_status'],
                atasanNotes: $validated['atasan_notes'] ?? null,
                financeNotes: $validated['finance_notes'] ?? null
            );

            return back()->with('success', "Status Atasan & Finance pada pengajuan {$pengajuan->nomor_pengajuan} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->withErrors(['admin_status' => $e->getMessage()]);
        }
    }

    /**
     * Delete a pengajuan at any time (Admin / Super Admin only).
     */
    public function destroy(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole(['super_admin', 'admin']), 403, 'Hanya Admin yang dapat menghapus pengajuan.');

        $nomor = $pengajuan->nomor_pengajuan;
        $this->pengajuanService->deletePengajuan($pengajuan, $user);

        $prev = url()->previous();
        if ($prev && (str_contains($prev, '/gomsn/pengajuan/' . $pengajuan->id) || str_contains($prev, '/edit'))) {
            return redirect()->route('gomsn.pengajuan.index', ['tab' => 'all'])
                ->with('success', "Pengajuan {$nomor} berhasil dihapus.");
        }

        return back()->with('success', "Pengajuan {$nomor} berhasil dihapus.");
    }

    /**
     * Helper to normalize items according to Jenis.
     */
    protected function normalizeItems(string $rawJenis, array $rawItems): array
    {
        $normalized = [];
        foreach ($rawItems as $rawItem) {
            if ($rawJenis === 'DANA') {
                $desc = ($rawItem['keperluan_dana'] ?? '') === 'Lainnya'
                    ? ($rawItem['keperluan_lainnya'] ?? 'Keperluan Lainnya')
                    : ($rawItem['keperluan_dana'] ?? $rawItem['deskripsi'] ?? 'Operasional');

                if (! empty($rawItem['personel']) && is_array($rawItem['personel'])) {
                    $desc .= ' [Personel: ' . implode(', ', $rawItem['personel']) . ']';
                }

                $nominal = (float) ($rawItem['jumlah_dana'] ?? $rawItem['harga_satuan'] ?? 0);
                $normalized[] = [
                    'deskripsi' => $desc,
                    'jumlah' => 1,
                    'harga_satuan' => $nominal,
                    'master_material_id' => null,
                ];
            } elseif ($rawJenis === 'STOK') {
                $material = ! empty($rawItem['master_material_id'])
                    ? MasterMaterial::find($rawItem['master_material_id'])
                    : null;

                $normalized[] = [
                    'master_material_id' => $rawItem['master_material_id'] ?? null,
                    'deskripsi' => $material ? $material->nama : ($rawItem['deskripsi'] ?? 'Barang Gudang'),
                    'jumlah' => (int) ($rawItem['jumlah'] ?? 1),
                    'harga_satuan' => 0,
                ];
            } elseif ($rawJenis === 'PERMINTAAN') {
                $normalized[] = [
                    'master_material_id' => null,
                    'deskripsi' => $rawItem['nama_barang'] ?? $rawItem['deskripsi'] ?? 'Barang Permintaan',
                    'jumlah' => (int) ($rawItem['jumlah'] ?? 1),
                    'harga_satuan' => 0,
                ];
            } else { // BELI
                $qty = (int) ($rawItem['jumlah'] ?? 1);
                $price = (float) ($rawItem['harga_satuan'] ?? 0);
                $normalized[] = [
                    'master_material_id' => null,
                    'deskripsi' => $rawItem['nama_barang'] ?? $rawItem['deskripsi'] ?? 'Barang Pengadaan',
                    'jumlah' => $qty,
                    'harga_satuan' => $price,
                ];
            }
        }

        return $normalized;
    }

    /**
     * Show detail of pengajuan.
     */
    public function show(Request $request, Pengajuan $pengajuan): View
    {
        $pengajuan->load(['user', 'atasan', 'details.material', 'approvals.approver', 'transferUser']);
        $stageStates = $this->resolveApprovalStageStates($pengajuan);

        return view('gomsn.pengajuan.show', compact('pengajuan', 'stageStates'));
    }

    /**
     * Submit draft to Atasan or direct to Finance if requester is Atasan (§8.1).
     */
    public function submit(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        try {
            $directToFinance = $this->shouldSubmitDirectToFinance($request->user());
            $this->pengajuanService->submitPengajuan($pengajuan, $request->user(), directToFinance: $directToFinance);

            $msg = $directToFinance
                ? 'Pengajuan Anda berhasil diteruskan langsung ke Finance.'
                : 'Pengajuan berhasil diajukan ke Atasan.';

            return redirect()->route('gomsn.pengajuan.show', $pengajuan)->with('success', $msg);
        } catch (Exception $e) {
            return back()->withErrors(['submit' => $e->getMessage()]);
        }
    }

    /**
     * Approve by Atasan (AC-10: strictly blocks self-approval).
     */
    public function approveAtasan(Request $request, Pengajuan $pengajuan): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if ($user && $user->hasRole('ceo')) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Akun CEO hanya memiliki akses monitoring.'], 403);
            }
            abort(403, 'Akun CEO hanya memiliki akses monitoring.');
        }

        if (! $this->isAtasanUser($user)) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Anda tidak memiliki hak akses persetujuan atasan.'], 403);
            }
            abort(403, 'Anda tidak memiliki hak akses persetujuan atasan.');
        }

        // Hanya atasan yang dituju yang boleh menyetujui (kecuali super_admin / admin)
        if (! $user->hasRole(['super_admin', 'admin']) && $pengajuan->atasan_id && $pengajuan->atasan_id !== $user->id) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Pengajuan ini ditujukan kepada atasan lain.'], 403);
            }
            abort(403, 'Pengajuan ini ditujukan kepada atasan lain.');
        }

        try {
            $this->pengajuanService->approveAtasan($pengajuan, $user, $request->input('notes'));

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Pengajuan {$pengajuan->nomor_pengajuan} telah disetujui dan diteruskan ke Finance.",
                    'pengajuan_id' => $pengajuan->id,
                    'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
                    'status' => $pengajuan->fresh()->status,
                ]);
            }

            $targetUrl = $this->determineRedirectWithHash($request, $pengajuan);

            return redirect()->to($targetUrl)
                ->with('success', "Pengajuan {$pengajuan->nomor_pengajuan} telah disetujui dan diteruskan ke Finance.")
                ->with('target_pengajuan_id', $pengajuan->id);
        } catch (Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['approve' => $e->getMessage()]);
        }
    }

    /**
     * Approve by Executive (CEO / HRD) for large amounts (§8.1, AC-10).
     */
    public function approveExecutive(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('gomsn.pengajuan.approve_executive') && ! $user->hasRole(['ceo', 'hrd', 'super_admin'])) {
            abort(403, 'Anda tidak memiliki hak akses persetujuan eksekutif.');
        }

        try {
            $this->pengajuanService->approveExecutive($pengajuan, $user, $request->input('notes'));

            $targetUrl = $this->determineRedirectWithHash($request, $pengajuan);

            return redirect()->to($targetUrl)
                ->with('success', 'Pengajuan telah disetujui oleh Eksekutif.')
                ->with('target_pengajuan_id', $pengajuan->id);
        } catch (Exception $e) {
            return back()->withErrors(['approve' => $e->getMessage()]);
        }
    }

    /**
     * Disburse funds or release stock by Finance (§8.1).
     * Finance regulates warehouse inventory and cash disbursement.
     */
    public function disburse(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('gomsn.pengajuan.approve_finance') && ! $user->hasRole(['finance', 'super_admin', 'admin'])) {
            abort(403, 'Hanya bagian Finance yang berwenang mengatur stok dan memproses pencairan.');
        }

        $targetUrl = $this->determineRedirectWithHash($request, $pengajuan);

        // If STOK: Finance releases goods directly from inventory
        if ($pengajuan->jenis === 'STOK') {
            try {
                $notes = $request->input('notes') ?: ($request->input('metode_pencairan') ? 'Metode: ' . $request->input('metode_pencairan') : null);
                $this->pengajuanService->releaseStockFinance($pengajuan, $user, $notes);

                return redirect()->to($targetUrl)
                    ->with('success', 'Barang berhasil dikeluarkan dari stok gudang dan diserahkan oleh Finance.')
                    ->with('target_pengajuan_id', $pengajuan->id);
            } catch (Exception $e) {
                return back()->withErrors(['disburse' => $e->getMessage()]);
            }
        }

        // If DANA / BELI: Finance transfers funds with transfer proof (optional for transfer, omitted for cash)
        $request->validate([
            'bukti_transfer' => ['nullable', 'file', 'mimes:jpeg,png,jpg,pdf', 'max:4096'],
        ]);

        $path = $request->hasFile('bukti_transfer')
            ? $request->file('bukti_transfer')->store('gomsn/transfer_proofs', 'private')
            : null;

        $metode = $request->input('metode_pencairan');
        $customNotes = $request->input('notes');
        $notesCombined = $customNotes
            ? ($metode ? "Metode: {$metode} | {$customNotes}" : $customNotes)
            : ($metode ? "Metode: {$metode}" : null);

        try {
            $this->pengajuanService->disburseFinance($pengajuan, $user, $path, $notesCombined);

            return redirect()->to($targetUrl)
                ->with('success', 'Dana pengajuan telah dicairkan dan dicatat oleh Finance.')
                ->with('target_pengajuan_id', $pengajuan->id);
        } catch (Exception $e) {
            return back()->withErrors(['disburse' => $e->getMessage()]);
        }
    }

    /**
     * Alias for routes calling disburseFinance
     */
    public function disburseFinance(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        return $this->disburse($request, $pengajuan);
    }

    /**
     * Upload realization receipts (§8.1).
     */
    public function uploadRealization(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $nominal = $request->input('nominal_realisasi') ?? $request->input('realization_amount');
        $notes = $request->input('realisasi_notes') ?? $request->input('realization_notes') ?? $request->input('notes');
        $file = $request->file('bukti_realisasi') ?? $request->file('realization_proof');

        if ($nominal !== null) {
            $request->merge(['nominal_realisasi' => $nominal]);
        }
        if ($notes !== null) {
            $request->merge(['realisasi_notes' => $notes]);
        }
        if ($file !== null && ! $request->hasFile('bukti_realisasi')) {
            $request->files->set('bukti_realisasi', $file);
        }

        $request->validate([
            'nominal_realisasi' => ['nullable', 'numeric', 'min:0'],
            'bukti_realisasi' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:12288'],
            'realisasi_notes' => ['nullable', 'string'],
        ]);

        $path = $request->hasFile('bukti_realisasi')
            ? $request->file('bukti_realisasi')->store('gomsn/realizations', 'private')
            : null;

        $nominalVal = $request->filled('nominal_realisasi')
            ? (float) $request->input('nominal_realisasi')
            : (float) $pengajuan->nominal_total;

        try {
            $this->pengajuanService->uploadRealization(
                pengajuan: $pengajuan,
                user: $request->user(),
                nominalRealisasi: $nominalVal,
                receiptPath: $path,
                notes: $request->input('realisasi_notes')
            );

            return back()->with('success', 'Bukti foto nota belanja berhasil disimpan.');
        } catch (Exception $e) {
            return back()->withErrors(['realization' => $e->getMessage()]);
        }
    }

    /**
     * Alias for routes calling submitRealization
     */
    public function submitRealization(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        return $this->uploadRealization($request, $pengajuan);
    }

    /**
     * Reject pengajuan (§8.1).
     */
    public function reject(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if ($request->user() && $request->user()->hasRole('ceo')) {
            abort(403, 'Akun CEO hanya memiliki akses monitoring.');
        }

        $stage = $request->input('stage', $pengajuan->current_approver_stage ?? 'atasan');

        if (! $request->user()->hasRole(['super_admin', 'admin']) && $pengajuan->atasan_id && $pengajuan->atasan_id !== $request->user()->id && $stage === 'atasan') {
            abort(403, 'Pengajuan ini ditujukan kepada atasan lain.');
        }

        $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->pengajuanService->rejectPengajuan(
                pengajuan: $pengajuan,
                approver: $request->user(),
                stage: $stage,
                reason: $request->input('reason')
            );

            $targetUrl = $this->determineRedirectWithHash($request, $pengajuan);

            return redirect()->to($targetUrl)
                ->with('success', 'Pengajuan telah ditolak.')
                ->with('target_pengajuan_id', $pengajuan->id);
        } catch (Exception $e) {
            return back()->withErrors(['reject' => $e->getMessage()]);
        }
    }

    /**
     * Determine redirect target so supervisor/finance stays on the specific pengajuan without jumping to the top of page.
     */
    protected function determineRedirectWithHash(Request $request, Pengajuan $pengajuan): string
    {
        $prev = url()->previous();
        if ($prev && (str_contains($prev, '/pengajuan/' . $pengajuan->id) || str_contains($prev, 'gomsn/pengajuan/' . $pengajuan->id))) {
            return route('gomsn.pengajuan.show', $pengajuan);
        }

        $cleanPrev = $prev ? explode('#', $prev)[0] : route('gomsn.pengajuan.approvals');

        if (app()->environment('testing')) {
            return $cleanPrev;
        }

        return $cleanPrev . '#pengajuan-' . $pengajuan->id;
    }

    /**
     * Securely serve financial proof files (transfer proof or realization receipt).
     */
    public function viewFile(Request $request, Pengajuan $pengajuan, string $type): Response
    {
        $user = $request->user();

        // Access control: only owner, approver, or finance/admin roles
        $isAuthorized = $user->id === $pengajuan->user_id
            || $user->id === $pengajuan->atasan_id
            || $user->id === $pengajuan->transfer_by
            || $user->hasRole(['super_admin', 'admin', 'finance', 'executive', 'manager_teknisi', 'hrd']);

        abort_unless($isAuthorized, 403, 'Anda tidak memiliki hak akses untuk melihat bukti keuangan ini.');

        $path = match ($type) {
            'transfer' => $pengajuan->bukti_transfer_path,
            'realization' => $pengajuan->bukti_realisasi_path,
            default => null,
        };

        if (! $path) {
            abort(404, 'Bukti file tidak ditemukan.');
        }

        // Check private disk first, then public disk for legacy files
        if (Storage::disk('private')->exists($path)) {
            return Storage::disk('private')->response($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404, 'File lampiran tidak tersedia di server storage.');
    }
}
