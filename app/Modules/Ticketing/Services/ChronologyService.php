<?php

namespace App\Modules\Ticketing\Services;

use App\Models\IntervalBreach;
use App\Models\TicketChronology;
use App\Models\Tiket;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FcmService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChronologyService
{
    public const VALID_CATEGORIES = [
        'IZIN',
        'OTDR',
        'TRACING',
        'MATERIAL',
        'JOINTING',
        'LINK_UP',
        'SELESAI',
        'LAIN',
        'SYSTEM',
    ];

    /**
     * Add an append-only chronology entry with 30-min compliance tracking (§7.3).
     */
    public function addChronology(
        Tiket $tiket,
        User $user,
        string $category,
        string $message,
        ?string $photoPath = null,
        ?string $videoPath = null,
        ?float $latitude = null,
        ?float $longitude = null,
        ?float $gpsAccuracy = null,
        ?Carbon $createdAt = null,
        ?int $replyToId = null
    ): TicketChronology {
        $category = strtoupper(trim($category));
        if (! in_array($category, self::VALID_CATEGORIES, true)) {
            throw new InvalidArgumentException("Kategori kronologis '{$category}' tidak valid.");
        }

        $now = $createdAt ?? Carbon::now();

        return DB::transaction(function () use (
            $tiket,
            $user,
            $category,
            $message,
            $photoPath,
            $videoPath,
            $latitude,
            $longitude,
            $gpsAccuracy,
            $now,
            $replyToId
        ): TicketChronology {
            // Find last chronology before this one
            /** @var TicketChronology|null $lastChronology */
            $lastChronology = $tiket->chronologies()->reorder()->latest('id')->first();

            // Resolve cached reverse geocoded address if lat/lng given
            $address = null;
            if ($latitude !== null && $longitude !== null) {
                $address = $this->reverseGeocode($latitude, $longitude);
            }

            // Clamp GPS accuracy to safe decimal(6,2) range [0, 9999.99] to prevent MySQL 1264 numeric overflow
            $clampedGpsAccuracy = $gpsAccuracy !== null ? min(9999.99, max(0.0, (float) $gpsAccuracy)) : null;

            $payload = [
                'tiket_id' => $tiket->id,
                'user_id' => $user->id,
                'category' => $category,
                'message' => $message,
                'photo_path' => $photoPath,
                'video_path' => $videoPath,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'gps_accuracy' => $clampedGpsAccuracy,
                'location_address' => $address,
                'created_at' => $now,
            ];

            if ($replyToId && \Illuminate\Support\Facades\Schema::hasColumn('ticket_chronologies', 'reply_to_id')) {
                $payload['reply_to_id'] = $replyToId;
            }

            $chronology = TicketChronology::query()->create($payload);

            // If ticket was still OPEN, mark first response and set to PROSES (§7.2)
            if ($tiket->status === 'OPEN' && $category !== 'SYSTEM') {
                $tiket->status = 'PROSES';
                $tiket->first_response_at = $now;
                $tiket->save();

                $tiket->statusHistories()->create([
                    'from_status' => 'OPEN',
                    'to_status' => 'PROSES',
                    'changed_by' => $user->id,
                    'reason' => 'Respon pertama teknisi melalui input kronologis',
                    'created_at' => $now,
                ]);
            }

            // Check 30-minute interval compliance (§7.3)
            // Only check when in PROSES and not during active Stop Clock
            $activeStopClock = $tiket->activeStopClock()->exists();
            if ($tiket->status === 'PROSES' && ! $activeStopClock) {
                $referenceTime = $lastChronology ? $lastChronology->created_at : $tiket->first_response_at;
                if ($referenceTime) {
                    $elapsedMinutes = (int) abs($referenceTime->diffInMinutes($now));
                    if ($elapsedMinutes > 30) {
                        IntervalBreach::query()->create([
                            'tiket_id' => $tiket->id,
                            'breached_at' => $now,
                            'elapsed_minutes' => $elapsedMinutes,
                            'previous_chronology_id' => $lastChronology?->id,
                            'current_chronology_id' => $chronology->id,
                            'created_at' => $now,
                        ]);
                    }
                }
            }

            AuditLogger::record(
                action: 'ticket.chronology.add',
                auditable: $chronology,
                newValues: ['category' => $category, 'message' => mb_substr($message, 0, 100)],
                reason: "Entri kronologis ({$category}) ditambahkan",
                actorId: $user->id
            );

            Cache::forget("tiket_chronology_reminder_{$tiket->id}");

            return $chronology;
        });
    }

    /**
     * Get current 30-minute interval compliance status (§7.3).
     * Returns: 'NORMAL' (<= 20m), 'WARNING' (21-30m), 'OVERDUE' (> 30m), 'STOP_CLOCK'.
     */
    public function getIntervalStatus(Tiket $tiket, ?Carbon $now = null): string
    {
        if ($tiket->activeStopClock()->exists()) {
            return 'STOP_CLOCK';
        }

        if (! in_array($tiket->status, ['PROSES', 'OPEN'], true)) {
            return 'NORMAL';
        }

        $currentTime = $now ?? Carbon::now();
        $lastChronology = $tiket->relationLoaded('chronologies') && $tiket->chronologies->isNotEmpty()
            ? $tiket->chronologies->last()
            : $tiket->chronologies()->reorder()->latest('id')->first();
        $referenceTime = $lastChronology?->created_at ?? $tiket->first_response_at ?? $tiket->tanggal_open;

        if (! $referenceTime) {
            return 'NORMAL';
        }

        $elapsed = (int) abs($referenceTime->diffInMinutes($currentTime));

        if ($elapsed <= 20) {
            return 'NORMAL';
        }

        if ($elapsed <= 30) {
            return 'WARNING';
        }

        return 'OVERDUE';
    }

    /**
     * Reverse geocoding with 3-decimal rounding cache to prevent external API hammering (§7.3, §10.2).
     */
    public function reverseGeocode(float $latitude, float $longitude): string
    {
        $latRound = round($latitude, 3);
        $lngRound = round($longitude, 3);
        $cacheKey = "geo_addr_{$latRound}_{$lngRound}";

        return Cache::remember($cacheKey, 86400, function () use ($latRound, $lngRound): string {
            // Default mock/local format; when connecting to Nominatim in production, uses whitelist SSRF
            return "Lokasi ({$latRound}, {$lngRound})";
        });
    }

    /**
     * Notify assigned technicians every 30 minutes when an active ticket has no chronology update.
     *
     * @return array{checked: int, notified: int, details: array<int, array<string, mixed>>}
     */
    public function sendStaleChronologyReminders(?Carbon $now = null): array
    {
        $currentTime = $now ?? Carbon::now('Asia/Jakarta');

        $tickets = Tiket::query()
            ->with(['assignees:id,name'])
            ->whereIn('status', ['OPEN', 'PROSES'])
            ->whereHas('assignees')
            ->whereDoesntHave('activeStopClock')
            ->get();

        $notifiedCount = 0;
        $details = [];

        foreach ($tickets as $tiket) {
            $lastChronology = $tiket->chronologies()
                ->where('category', '!=', 'SYSTEM')
                ->reorder()
                ->latest('id')
                ->first();

            $referenceTime = $lastChronology?->created_at
                ?? $tiket->first_response_at
                ?? $tiket->tanggal_open
                ?? $tiket->created_at;

            if (! $referenceTime) {
                continue;
            }

            $elapsedMinutes = (int) $referenceTime->diffInMinutes($currentTime, false);
            if ($elapsedMinutes < 30) {
                continue;
            }

            // Send at most once every 30 minutes until a new chronology is added
            $cooldownKey = "tiket_chronology_reminder_{$tiket->id}";
            if (! Cache::add($cooldownKey, $currentTime->timestamp, now()->addMinutes(29))) {
                continue;
            }

            $assigneeIds = $tiket->assignees
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            if (empty($assigneeIds)) {
                continue;
            }

            $targetLabel = $tiket->kategori_tiket === 'BACKBONE'
                ? ($tiket->backbone_segment ?: 'Backbone')
                : ($tiket->customer_name ?: 'Broadband');

            try {
                app(FcmService::class)->sendToUsers(
                    userIds: $assigneeIds,
                    eventType: 'tiket',
                    title: "Pengingat Update Kronologis [{$tiket->no_tiket}]",
                    body: "Sudah {$elapsedMinutes} menit belum ada update kronologis untuk tiket {$tiket->no_tiket} ({$targetLabel}). Ketuk untuk membuka detail tiket.",
                    deepLink: route('tickets.show', $tiket->id),
                    extraData: [
                        'reference_id' => $tiket->id,
                        'tag' => 'tiket-chronology-reminder-' . $tiket->id,
                    ]
                );
                $notifiedCount++;
                $details[] = [
                    'tiket_id' => $tiket->id,
                    'no_tiket' => $tiket->no_tiket,
                    'elapsed_minutes' => $elapsedMinutes,
                    'user_ids' => $assigneeIds,
                ];
            } catch (\Throwable) {
                Cache::forget($cooldownKey);
            }
        }

        return [
            'checked' => $tickets->count(),
            'notified' => $notifiedCount,
            'details' => $details,
        ];
    }
}
