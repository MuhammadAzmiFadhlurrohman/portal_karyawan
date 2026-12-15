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
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\Response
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

        // Export Excel (.xlsx) jika diminta
        if ($request->has('export') && $request->input('export') === 'excel') {
            if (! $canExport) {
                abort(403, 'Aksi export tidak diizinkan untuk role karyawan.');
            }
            $exportQuery = clone $monthBaseQuery;
            if ($selectedUserId) {
                $exportQuery->where('user_id', $selectedUserId);
            }
            return $this->exportOvertime(
                $exportQuery,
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
     * Export overtime data to styled native Excel (.xlsx).
     */
    protected function exportOvertime($query, int $bulan, int $tahun): \Symfony\Component\HttpFoundation\Response
    {
        $bulanNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $periodParts = [];
        if ($bulan > 0 && isset($bulanNames[$bulan])) {
            $periodParts[] = $bulanNames[$bulan];
        } else {
            $periodParts[] = 'Semua Bulan';
        }
        $periodParts[] = $tahun > 0 ? (string) $tahun : 'Semua Tahun';
        $periodLabel = implode(' ', $periodParts);

        $items = (clone $query)
            ->with(['user', 'approver'])
            ->orderBy('tanggal', 'asc')
            ->orderBy('jam_mulai', 'asc')
            ->get();

        $totalRequests = $items->count();
        $approvedCount = $items->whereIn('status', ['approved', 'approved_atasan', 'paid'])->count();
        $pendingCount = $items->where('status', 'pending')->count();
        $totalMinutes = (int) $items->sum('durasi_menit');
        $totalNominal = (int) $items->sum(fn ($i) => (int) $i->nominal_export);

        $totalHours = intdiv($totalMinutes, 60);
        $totalRemMins = $totalMinutes % 60;
        $totalDurationLabel = "{$totalHours} jam " . sprintf('%02d menit', $totalRemMins);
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
        $colCount = 15; // A..O

        // Row 1: Corporate Title Banner (A1:O1)
        $r1 = '';
        for ($c = 0; $c < $colCount; $c++) {
            $ref = $colLetters($c) . '1';
            $r1 .= $c === 0
                ? $strCell($ref, 'REKAPITULASI LEMBUR KARYAWAN — PT. MSN', 1)
                : "<c r=\"{$ref}\" s=\"1\"/>";
        }
        $rowsXml .= "<row r=\"1\" ht=\"30\" customHeight=\"1\">{$r1}</row>";

        // Row 2: Subtitle Banner (A2:O2)
        $r2 = '';
        $subtitle = "Periode: {$periodLabel}   |   Total Pengajuan: {$totalRequests}   |   Dicetak: {$printedAt}";
        for ($c = 0; $c < $colCount; $c++) {
            $ref = $colLetters($c) . '2';
            $r2 .= $c === 0
                ? $strCell($ref, $subtitle, 2)
                : "<c r=\"{$ref}\" s=\"2\"/>";
        }
        $rowsXml .= "<row r=\"2\" ht=\"21\" customHeight=\"1\">{$r2}</row>";

        // Row 3: Spacer
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';

        // Row 4: KPI Summary Strip (A4:O4)
        $r4 = $strCell('A4', 'Total Pengajuan:', 3)
            . $strCell('B4', '', 3)
            . $numCell('C4', $totalRequests, 4)
            . $strCell('D4', 'Disetujui / Dibayar:', 3)
            . $numCell('E4', $approvedCount, 4)
            . $strCell('F4', 'Menunggu:', 3)
            . $numCell('G4', $pendingCount, 4)
            . $strCell('H4', 'Total Durasi:', 3)
            . $strCell('I4', '', 3)
            . $strCell('J4', $totalDurationLabel, 4)
            . $strCell('K4', 'Total Uang Lembur:', 3)
            . $strCell('L4', '', 3)
            . $numCell('M4', $totalNominal, 5)
            . $strCell('N4', '', 5)
            . $strCell('O4', '', 5);
        $rowsXml .= "<row r=\"4\" ht=\"23\" customHeight=\"1\">{$r4}</row>";

        // Row 5: Spacer
        $rowsXml .= '<row r="5" ht="10" customHeight="1"/>';

        // Row 6: Table Column Headers
        $headers = [
            'No',
            'Nomor Lembur',
            'Nama Karyawan',
            'Divisi',
            'Tanggal',
            'Jenis Lembur',
            'Jam Mulai',
            'Jam Selesai',
            'Durasi (Menit)',
            'Durasi (Jam)',
            'Alasan / Pekerjaan',
            'Status',
            'Uang Lembur (Rp)',
            'Disetujui Oleh',
            'Tanggal Disetujui',
        ];
        $r6 = '';
        foreach ($headers as $cIdx => $hText) {
            $r6 .= $strCell($colLetters($cIdx) . '6', $hText, 6);
        }
        $rowsXml .= "<row r=\"6\" ht=\"26\" customHeight=\"1\">{$r6}</row>";

        // Data Rows starting at Row 7
        $startRow = 7;
        $currentRow = $startRow;

        foreach ($items as $idx => $item) {
            $isAlt = ($idx % 2 === 1);
            $sCenter = $isAlt ? 8 : 7;
            $sLeft = $isAlt ? 10 : 9;
            $sCurrency = $isAlt ? 12 : 11;
            $sWrapLeft = $isAlt ? 21 : 20;

            $hours = intdiv((int) $item->durasi_menit, 60);
            $mins = ((int) $item->durasi_menit) % 60;
            $durasiStr = "{$hours} jam " . sprintf('%02d menit', $mins);
            $uangLembur = (int) $item->nominal_export;

            $alasanRaw = trim((string) ($item->alasan ?? ''));
            $alasanText = ($alasanRaw !== '' && $alasanRaw !== '0') ? $alasanRaw : '-';

            [$statusLabel, $statusStyle] = match ($item->status) {
                'paid' => ['Dibayar', 16],
                'approved', 'approved_atasan' => ['Disetujui Atasan', 17],
                'rejected' => ['Ditolak', 13],
                default => ['Menunggu', 18],
            };

            $rowHeight = max(22, min(60, 16 + (int) ceil(mb_strlen($alasanText) / 34) * 12));

            $rowCells = ''
                . $numCell("A{$currentRow}", $idx + 1, $sCenter)
                . $strCell("B{$currentRow}", (string) ($item->nomor_lembur ?? '-'), $sCenter)
                . $strCell("C{$currentRow}", strtoupper((string) ($item->user?->name ?? '-')), $sLeft)
                . $strCell("D{$currentRow}", (string) ($item->user?->division ?? '-'), $sLeft)
                . $strCell("E{$currentRow}", $item->tanggal ? $item->tanggal->format('d/m/Y') : '-', $sCenter)
                . $strCell("F{$currentRow}", (string) ($item->jenis_lembur ?? 'Lembur'), $sCenter)
                . $strCell("G{$currentRow}", $item->jam_mulai ? $item->jam_mulai->format('H:i') : '-', $sCenter)
                . $strCell("H{$currentRow}", $item->jam_selesai ? $item->jam_selesai->format('H:i') : '-', $sCenter)
                . $numCell("I{$currentRow}", (int) $item->durasi_menit, $sCenter)
                . $strCell("J{$currentRow}", $durasiStr, $sCenter)
                . $strCell("K{$currentRow}", $alasanText, $sWrapLeft)
                . $strCell("L{$currentRow}", $statusLabel, $statusStyle)
                . $numCell("M{$currentRow}", $uangLembur, $sCurrency)
                . $strCell("N{$currentRow}", (string) ($item->approver?->name ?? '-'), $sLeft)
                . $strCell("O{$currentRow}", $item->approved_at ? $item->approved_at->format('d/m/Y H:i') : '-', $sCenter);

            $rowsXml .= "<row r=\"{$currentRow}\" ht=\"{$rowHeight}\" customHeight=\"1\">{$rowCells}</row>";
            $currentRow++;
        }

        $lastDataRow = max($startRow, $currentRow - 1);
        $totalRow = $currentRow;

        // Totals Footer Row with SUM formulas
        if ($totalRequests > 0) {
            $rTot = ''
                . $strCell("A{$totalRow}", 'TOTAL KESELURUHAN', 14)
                . "<c r=\"B{$totalRow}\" s=\"14\"/>"
                . "<c r=\"C{$totalRow}\" s=\"14\"/>"
                . "<c r=\"D{$totalRow}\" s=\"14\"/>"
                . "<c r=\"E{$totalRow}\" s=\"14\"/>"
                . "<c r=\"F{$totalRow}\" s=\"14\"/>"
                . "<c r=\"G{$totalRow}\" s=\"14\"/>"
                . "<c r=\"H{$totalRow}\" s=\"14\"/>"
                . $formulaCell("I{$totalRow}", "SUM(I{$startRow}:I{$lastDataRow})", 14)
                . $strCell("J{$totalRow}", $totalDurationLabel, 14)
                . "<c r=\"K{$totalRow}\" s=\"14\"/>"
                . "<c r=\"L{$totalRow}\" s=\"14\"/>"
                . $formulaCell("M{$totalRow}", "SUM(M{$startRow}:M{$lastDataRow})", 15)
                . "<c r=\"N{$totalRow}\" s=\"14\"/>"
                . "<c r=\"O{$totalRow}\" s=\"14\"/>";
            $rowsXml .= "<row r=\"{$totalRow}\" ht=\"25\" customHeight=\"1\">{$rTot}</row>";
        }

        $colsXml = '<cols>'
            . '<col min="1" max="1" width="5" customWidth="1"/>'
            . '<col min="2" max="2" width="18" customWidth="1"/>'
            . '<col min="3" max="3" width="26" customWidth="1"/>'
            . '<col min="4" max="4" width="16" customWidth="1"/>'
            . '<col min="5" max="5" width="13" customWidth="1"/>'
            . '<col min="6" max="6" width="18" customWidth="1"/>'
            . '<col min="7" max="7" width="11" customWidth="1"/>'
            . '<col min="8" max="8" width="12" customWidth="1"/>'
            . '<col min="9" max="9" width="14" customWidth="1"/>'
            . '<col min="10" max="10" width="17" customWidth="1"/>'
            . '<col min="11" max="11" width="38" customWidth="1"/>'
            . '<col min="12" max="12" width="18" customWidth="1"/>'
            . '<col min="13" max="13" width="19" customWidth="1"/>'
            . '<col min="14" max="14" width="22" customWidth="1"/>'
            . '<col min="15" max="15" width="18" customWidth="1"/>'
            . '</cols>';

        $merges = [
            'A1:O1',
            'A2:O2',
            'A4:B4',
            'H4:I4',
            'K4:L4',
            'M4:O4',
        ];
        if ($totalRequests > 0) {
            $merges[] = "A{$totalRow}:H{$totalRow}";
        }
        $mergeXml = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $m) {
            $mergeXml .= "<mergeCell ref=\"{$m}\"/>";
        }
        $mergeXml .= '</mergeCells>';

        $autoFilterXml = $totalRequests > 0 ? "<autoFilter ref=\"A6:O{$lastDataRow}\"/>" : '';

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
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF065F46"/></font>'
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
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>'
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
            . '<xf numFmtId="0" fontId="8" fillId="9" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="8" fillId="9" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="9" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="10" fillId="10" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="11" fillId="11" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $tmpPath = tempnam(sys_get_temp_dir(), 'lembur_exp_') . '.xlsx';
        $zip = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rekap Lembur" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $filename = "Lembur_Karyawan_{$tahun}_{$bulan}_" . date('Ymd_His') . '.xlsx';

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ])->deleteFileAfterSend(true);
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

