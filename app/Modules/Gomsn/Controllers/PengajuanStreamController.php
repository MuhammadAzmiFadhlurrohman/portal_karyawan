<?php

namespace App\Modules\Gomsn\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PengajuanStreamController extends Controller
{
    /**
     * Check if user is Atasan.
     */
    protected function isAtasanUser(?User $user): bool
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
     * Check if user is Finance.
     */
    protected function isFinanceUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('gomsn.pengajuan.approve_finance')
            || $user->hasRole(['finance', 'super_admin']);
    }

    /**
     * Get pending count for Atasan.
     */
    protected function getAtasanPendingCount(User $user): int
    {
        $q = Pengajuan::where('status', 'menunggu_atasan')->where('user_id', '!=', $user->id);
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $q->where('atasan_id', $user->id);
        }

        return $q->count();
    }

    /**
     * Get pending count for Finance.
     */
    protected function getFinancePendingCount(User $user): int
    {
        return 0; // Pencairan finance tidak dihitung sebagai notif/badge
    }

    /**
     * Get KPI summary for Atasan approvals page.
     */
    protected function getAtasanKpi(User $user): array
    {
        $baseQ = Pengajuan::where('user_id', '!=', $user->id);
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $baseQ->where('atasan_id', $user->id);
        }

        $total = (clone $baseQ)->count();
        $approved = (clone $baseQ)->whereIn('status', ['menunggu_finance', 'menunggu_executive', 'dicairkan', 'menunggu_bukti', 'selesai'])->count();
        $rejected = (clone $baseQ)->where('status', 'ditolak')->count();
        $totalDana = (clone $baseQ)->whereIn('status', ['menunggu_finance', 'menunggu_executive', 'dicairkan', 'menunggu_bukti', 'selesai'])->sum('nominal_total');

        return [
            'total' => $total,
            'approved' => $approved,
            'rejected' => $rejected,
            'total_dana_formatted' => 'Rp ' . number_format((float) $totalDana, 0, ',', '.'),
        ];
    }

    /**
     * Server-Sent Events (SSE) live stream for Pengajuan updates.
     */
    public function stream(Request $request): StreamedResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        // Release PHP session lock immediately so other requests from this user are never blocked
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $response = new StreamedResponse(function () use ($user, $request) {
            @ini_set('zlib.output_compression', '0');
            @ini_set('implicit_flush', '1');
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            ob_implicit_flush(1);

            $isAtasan = $this->isAtasanUser($user);
            $isFinance = $this->isFinanceUser($user);

            // Reconnection retry interval (in milliseconds)
            echo "retry: 2500\n\n";

            // Initial badge counts synchronization
            $atasanCount = $isAtasan ? $this->getAtasanPendingCount($user) : 0;
            $financeCount = $isFinance ? $this->getFinancePendingCount($user) : 0;

            $initialSync = [
                'badge_atasan' => $atasanCount,
                'badge_finance' => $financeCount,
                'kpi_atasan' => $isAtasan ? $this->getAtasanKpi($user) : null,
            ];
            echo "event: sync\n";
            echo "data: " . json_encode($initialSync) . "\n\n";
            flush();

            // Track last checked timestamp (using client Last-Event-ID if available, else 3 seconds ago)
            $lastEventTime = $request->header('Last-Event-ID');
            $lastChecked = $lastEventTime ? date('Y-m-d H:i:s', (int) $lastEventTime) : now()->subSeconds(3)->toDateTimeString();

            $maxSeconds = 25; // Stream for ~25s then finish gracefully so browser EventSource reconnects cleanly
            $start = time();

            while ((time() - $start) < $maxSeconds) {
                if (connection_aborted()) {
                    break;
                }

                $nowStr = now()->toDateTimeString();
                $recentItems = Pengajuan::with(['user', 'details.material', 'approvals.approver', 'atasan'])
                    ->where('updated_at', '>=', $lastChecked)
                    ->orderBy('updated_at', 'asc')
                    ->get();

                if ($recentItems->isNotEmpty()) {
                    $lastChecked = $nowStr;
                    $currentTimestamp = time();

                    foreach ($recentItems as $item) {
                        // 1. Check if relevant to Atasan
                        $isRelevantToAtasan = $isAtasan
                            && ($user->hasRole(['super_admin', 'admin']) || (int) $item->atasan_id === (int) $user->id)
                            && (int) $item->user_id !== (int) $user->id;

                        if ($isRelevantToAtasan) {
                            $rowHtml = '';
                            $cardHtml = '';
                            try {
                                $rowHtml = view('gomsn.pengajuan.partials.approval_row', ['item' => $item])->render();
                                $cardHtml = view('gomsn.pengajuan.partials.approval_card', ['item' => $item])->render();
                            } catch (\Throwable $e) {}

                            $atasanPayload = [
                                'id' => $item->id,
                                'nomor' => $item->nomor_pengajuan,
                                'status' => $item->status,
                                'jenis' => strtolower($item->jenis),
                                'user_name' => $item->user?->name ?? 'Karyawan MSN',
                                'badge_atasan' => $this->getAtasanPendingCount($user),
                                'kpi' => $this->getAtasanKpi($user),
                                'row_html' => $rowHtml,
                                'card_html' => $cardHtml,
                                'notification' => [
                                    'title' => 'Pengajuan Karyawan',
                                    'message' => 'Pengajuan #' . $item->id . ' (' . ($item->user?->name ?? 'Karyawan') . ' - ' . ucfirst(strtolower($item->jenis)) . ') berstatus ' . str_replace('_', ' ', $item->status),
                                ],
                            ];

                            echo "id: {$currentTimestamp}\n";
                            echo "event: pengajuan_atasan\n";
                            echo "data: " . json_encode($atasanPayload) . "\n\n";
                            flush();
                        }

                        // 2. Check if relevant to Finance
                        $isRelevantToFinance = $isFinance
                            && in_array($item->status, ['menunggu_finance', 'dicairkan', 'menunggu_bukti', 'selesai', 'ditolak'], true);

                        if ($isRelevantToFinance) {
                            $rowHtmlFinance = '';
                            $cardHtmlFinance = '';
                            try {
                                $rowHtmlFinance = view('gomsn.pengajuan.partials.finance_row', ['item' => $item, 'isMyOwnView' => false])->render();
                                $cardHtmlFinance = view('gomsn.pengajuan.partials.finance_card', ['item' => $item])->render();
                            } catch (\Throwable $e) {}

                            $financePayload = [
                                'id' => $item->id,
                                'nomor' => $item->nomor_pengajuan,
                                'status' => $item->status,
                                'jenis' => strtolower($item->jenis),
                                'user_name' => $item->user?->name ?? 'Karyawan MSN',
                                'badge_finance' => $this->getFinancePendingCount($user),
                                'row_html' => $rowHtmlFinance,
                                'card_html' => $cardHtmlFinance,
                                'notification' => [
                                    'title' => 'Pengajuan Finance',
                                    'message' => 'Pengajuan #' . $item->id . ' (' . ($item->user?->name ?? 'Karyawan') . ') siap diproses/diperbarui.',
                                ],
                            ];

                            echo "id: {$currentTimestamp}\n";
                            echo "event: pengajuan_finance\n";
                            echo "data: " . json_encode($financePayload) . "\n\n";
                            flush();
                        }
                    }
                }

                // Heartbeat to keep connection alive
                echo ": ping " . time() . "\n\n";
                flush();

                sleep(2);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }
}
