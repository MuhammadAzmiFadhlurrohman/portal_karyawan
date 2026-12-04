<?php

namespace App\Modules\Ticketing\Services;

use App\Models\Tiket;
use App\Services\FcmService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class ActiveJobNotificationService
{
    public function __construct(
        protected FcmService $fcmService,
    ) {}

    /**
     * Send or refresh the persistent active-job PWA notification on assigned technicians' phones.
     *
     * @param  array<int|string>  $userIds
     * @param  'dispatch'|'progress'|'critical'  $phase
     */
    public function notifyActiveJob(Tiket $tiket, array $userIds, string $phase = 'dispatch', bool $renotify = true): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (empty($ids)) {
            return;
        }

        $this->forgetUserActiveTicketCache($ids);

        $noTiket = $tiket->no_tiket ?: $tiket->nomor_tiket ?: ('#' . $tiket->id);
        $target = $tiket->customer_name ?: ($tiket->backbone_segment ?: $tiket->kategori_tiket);
        $priority = $tiket->prioritas ?: 'P2';
        $issue = trim((string) ($tiket->tipe_gangguan ?: $tiket->problem_description ?: $tiket->kategori_tiket));
        if (mb_strlen($issue) > 65) {
            $issue = mb_substr($issue, 0, 62) . '...';
        }

        $slaInfo = $this->formatSlaRemaining($tiket);

        if ($phase === 'dispatch') {
            $title = "🔧 Tugas Aktif: {$noTiket} [{$priority}]";
            $body = "{$target} • Kendala: {$issue} • {$slaInfo['label']}";
        } elseif ($phase === 'critical') {
            $title = $slaInfo['overdue']
                ? "🚨 SLA Terlewat: {$noTiket}"
                : "⚠️ SLA Hampir Habis: {$noTiket}";
            $body = "{$target} • {$slaInfo['label']}! Segera selesaikan atau aktifkan Stop Clock jika ada kendala.";
        } else {
            $statusLabel = str_replace('_', ' ', (string) $tiket->status);
            $title = "⏳ Dalam Pengerjaan: {$noTiket}";
            $body = "{$target} • Status: {$statusLabel} • {$slaInfo['label']}. Jangan lupa update kronologis / Closing Awal.";
        }

        $this->fcmService->sendToUsers(
            userIds: $ids,
            eventType: 'tiket',
            title: $title,
            body: $body,
            deepLink: route('tickets.show', $tiket->id),
            extraData: [
                'reference_id' => $tiket->id,
                'tag' => 'active-job-' . $tiket->id,
                'is_active_job' => '1',
                'renotify' => $renotify ? 'true' : 'false',
                'skip_inbox_log' => $phase === 'progress' ? '1' : '0',
            ]
        );
    }

    /**
     * Clear the persistent active-job notification when Closing Awal / Close / Cancel completes.
     *
     * @param  array<int|string>|null  $userIds
     */
    public function clearActiveJob(Tiket $tiket, ?array $userIds = null): void
    {
        $ids = $userIds !== null
            ? array_values(array_unique(array_filter(array_map('intval', $userIds))))
            : $tiket->assignees()->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        if (empty($ids)) {
            return;
        }

        $this->forgetUserActiveTicketCache($ids);

        $noTiket = $tiket->no_tiket ?: $tiket->nomor_tiket ?: ('#' . $tiket->id);
        $target = $tiket->customer_name ?: ($tiket->backbone_segment ?: $tiket->kategori_tiket);

        $this->fcmService->sendToUsers(
            userIds: $ids,
            eventType: 'tiket',
            title: "✅ Tugas Selesai: {$noTiket}",
            body: "{$target} telah selesai ditangani.",
            deepLink: route('tickets.show', $tiket->id),
            extraData: [
                'reference_id' => $tiket->id,
                'tag' => 'active-job-' . $tiket->id,
                'action' => 'CLOSE_ACTIVE_JOB',
                'renotify' => 'false',
                'skip_inbox_log' => '1',
            ]
        );
    }

    /**
     * @param  array<int>  $userIds
     */
    public function forgetUserActiveTicketCache(array $userIds): void
    {
        foreach ($userIds as $uid) {
            Cache::forget("user_active_ticket_{$uid}");
        }
    }

    /**
     * @return array{label: string, overdue: bool, remaining_minutes: int|null}
     */
    public function formatSlaRemaining(Tiket $tiket): array
    {
        $targetMinutes = (int) ($tiket->sla_target_minutes ?? 0);
        if (! $tiket->sla_deadline && $tiket->tanggal_open && $targetMinutes > 0) {
            $deadline = Carbon::parse($tiket->tanggal_open, 'Asia/Jakarta')
                ->addMinutes($targetMinutes + (int) ($tiket->total_stop_clock_minutes ?? 0));
        } elseif ($tiket->sla_deadline) {
            $deadline = Carbon::parse($tiket->sla_deadline, 'Asia/Jakarta');
        } else {
            return [
                'label' => $targetMinutes > 0 ? "Target SLA: {$targetMinutes}m" : 'Tiket Aktif',
                'overdue' => false,
                'remaining_minutes' => null,
            ];
        }

        $now = now('Asia/Jakarta');
        $diffMinutes = (int) $now->diffInMinutes($deadline, false);

        if ($diffMinutes < 0) {
            $over = abs($diffMinutes);
            $h = intdiv($over, 60);
            $m = $over % 60;
            $fmt = $h > 0 ? "{$h}j {$m}m" : "{$m}m";
            return [
                'label' => "SLA terlewat {$fmt}",
                'overdue' => true,
                'remaining_minutes' => $diffMinutes,
            ];
        }

        $h = intdiv($diffMinutes, 60);
        $m = $diffMinutes % 60;
        $fmt = $h > 0 ? "{$h}j {$m}m" : "{$m}m";
        return [
            'label' => "Sisa SLA: {$fmt} (s/d {$deadline->format('H:i')} WIB)",
            'overdue' => false,
            'remaining_minutes' => $diffMinutes,
        ];
    }
}
