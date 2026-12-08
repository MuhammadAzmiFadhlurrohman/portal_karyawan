<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tiket extends Model
{
    use SoftDeletes;

    protected $table = 'tiket';

    protected $fillable = [
        'no_tiket',
        'kategori_tiket',
        'priority',
        'status',
        'sla_status',
        'sla_target_minutes',
        'total_stop_clock_minutes',
        'net_mttr_minutes',
        'backbone_segment',
        'status_link_impact',
        'wilayah',
        'tipe_penanganan',
        'customer_id',
        'customer_name',
        'customer_phone',
        'customer_address',
        'customer_odp',
        'customer_olt',
        'customer_snapshot',
        'is_ims_validated',
        'problem_temuan',
        'action_taken',
        'team_members',
        'catatan_tambahan',
        'redaman_sebelum',
        'redaman_sesudah',
        'has_link_up',
        'closing_awal_by',
        'closing_awal_at',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'tanggal_open',
        'first_response_at',
        'pending_verification_at',
        'tanggal_close',
        'reopened_count',
        'reopened_at',
        'reopened_reason',
        'cancelled_at',
        'cancelled_reason',
        'parent_ticket_id',
        'created_by',
    ];

    protected $casts = [
        'customer_snapshot' => 'array',
        'team_members' => 'array',
        'is_ims_validated' => 'boolean',
        'has_link_up' => 'boolean',
        'sla_target_minutes' => 'integer',
        'total_stop_clock_minutes' => 'integer',
        'net_mttr_minutes' => 'integer',
        'reopened_count' => 'integer',
        'redaman_sebelum' => 'decimal:2',
        'redaman_sesudah' => 'decimal:2',
        'tanggal_open' => 'datetime',
        'first_response_at' => 'datetime',
        'pending_verification_at' => 'datetime',
        'tanggal_close' => 'datetime',
        'reopened_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'closing_awal_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closingAwalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closing_awal_by');
    }

    public function verifierUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function parentTicket(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_ticket_id');
    }

    public function childTickets(): HasMany
    {
        return $this->hasMany(self::class, 'parent_ticket_id');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_assignees', 'tiket_id', 'user_id')
            ->withPivot(['id', 'role_in_team', 'assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function ticketAssignees(): HasMany
    {
        return $this->hasMany(TicketAssignee::class, 'tiket_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class, 'tiket_id')->orderBy('created_at', 'asc');
    }

    public function chronologies(): HasMany
    {
        return $this->hasMany(TicketChronology::class, 'tiket_id')->orderBy('created_at', 'asc');
    }

    public function breaches(): HasMany
    {
        return $this->hasMany(IntervalBreach::class, 'tiket_id');
    }

    public function stopClocks(): HasMany
    {
        return $this->hasMany(StopClock::class, 'tiket_id')->orderBy('started_at', 'asc');
    }

    public function activeStopClock(): HasOne
    {
        return $this->hasOne(StopClock::class, 'tiket_id')->whereNull('ended_at');
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(TicketHandover::class, 'tiket_id')->orderBy('created_at', 'asc');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TicketMaterial::class, 'tiket_id');
    }

    public function repairPoints(): HasMany
    {
        return $this->hasMany(RepairPoint::class, 'tiket_id');
    }

    public function jointClosures(): HasMany
    {
        return $this->hasMany(JointClosure::class, 'tiket_id');
    }

    public function coreManeuvers(): HasMany
    {
        return $this->hasMany(CoreManeuver::class, 'tiket_id');
    }

    /**
     * Resolve when MTTR starts: earliest technician assignment time, or null if no technician assigned yet.
     */
    public function getMttrStartTime(): ?Carbon
    {
        $assignees = $this->relationLoaded('assignees') ? $this->assignees : $this->assignees()->get();
        if ($assignees->isEmpty()) {
            return null;
        }

        $earliest = $assignees
            ->map(fn ($u) => $u->pivot?->assigned_at ? Carbon::parse($u->pivot->assigned_at) : null)
            ->filter()
            ->sortBy(fn (Carbon $dt) => $dt->timestamp)
            ->first();

        return $earliest ?? $this->first_response_at ?? $this->tanggal_open ?? $this->created_at;
    }

    /**
     * Compute current net elapsed minutes up to a reference time (or now).
     * Does not run if no technician has been assigned yet.
     */
    public function currentNetMinutes(?Carbon $referenceTime = null): int
    {
        $ref = $referenceTime ?? now();
        $start = $this->getMttrStartTime();
        if (! $start) {
            return 0;
        }

        $gross = (int) max(0, $start->diffInMinutes($ref, false));
        $stopClock = $this->total_stop_clock_minutes;

        // If currently in active stop clock, subtract active ongoing portion too
        $activeStop = $this->activeStopClock;
        if ($activeStop && $activeStop->started_at) {
            $ongoingStop = (int) $activeStop->started_at->diffInMinutes($ref);
            $stopClock += max(0, $ongoingStop);
        }

        return max(0, $gross - $stopClock);
    }

    /**
     * Check if currently overdue beyond SLA target (§7.7).
     */
    public function isOverdue(?Carbon $referenceTime = null): bool
    {
        if ($this->sla_status === 'LEBIH') {
            return true;
        }

        if (in_array($this->status, ['CLOSE', 'CANCELLED'], true)) {
            return $this->sla_status === 'LEBIH';
        }

        if (! $this->getMttrStartTime()) {
            return false;
        }

        return $this->currentNetMinutes($referenceTime) > $this->sla_target_minutes;
    }

    /**
     * Mobile card stripe indicator color (§11, AC-08).
     * Merah: LEBIH / OVERDUE
     * Biru: OPEN
     * Kuning: PROSES / PENDING_VERIFIKASI
     * Hijau: CLOSE
     * Abu-abu: CANCELLED
     */
    public function getFormattedMttrAttribute(): string
    {
        $min = $this->net_mttr_minutes ?? $this->currentNetMinutes();
        if ($min <= 0) {
            return '-';
        }
        $h = floor($min / 60);
        $m = $min % 60;
        if ($h > 0 && $m > 0) {
            return "{$h} Jam {$m} Menit";
        }
        if ($h > 0) {
            return "{$h} Jam";
        }
        return "{$m} Menit";
    }

    public function getFormattedSlaTargetAttribute(): string
    {
        $target = $this->sla_target_minutes ?? 360;
        $h = round($target / 60, 1);
        return "{$h} Jam";
    }

    public function getCloserAttribute(): ?User
    {
        return $this->verifierUser ?? $this->closingAwalUser;
    }

    public function getAssignedLeadAttribute(): ?User
    {
        return $this->assignees->firstWhere('pivot.role_in_team', 'lead') 
            ?? $this->assignees->first();
    }

    /**
     * Mobile card stripe indicator color (§11, AC-08).
     */
    public function stripeColor(): string
    {
        if ($this->status === 'CANCELLED') {
            return 'gray';
        }

        if ($this->isOverdue()) {
            return 'red';
        }

        return match ($this->status) {
            'OPEN' => 'blue',
            'PROSES', 'PENDING_VERIFIKASI' => 'yellow',
            'CLOSE' => 'green',
            default => 'blue',
        };
    }

    /**
     * Fingerprint of ticket detail state for live UI synchronization.
     */
    public function liveStateHash(): string
    {
        $assigneeIds = $this->assignees()->pluck('users.id')->sort()->implode(',');
        $activeStopClockId = $this->activeStopClock()->value('id');

        return md5(implode('|', [
            (string) $this->status,
            (string) ($this->updated_at?->timestamp ?? 0),
            (string) ($this->first_response_at?->timestamp ?? 0),
            (string) ($this->closing_awal_at?->timestamp ?? 0),
            (string) ($this->tanggal_close?->timestamp ?? 0),
            (string) ($this->total_stop_clock_minutes ?? 0),
            (string) ($this->net_mttr_minutes ?? ''),
            $assigneeIds,
            (string) ($activeStopClockId ?? ''),
            (string) $this->chronologies()->count(),
            (string) $this->jointClosures()->count(),
            (string) $this->coreManeuvers()->count(),
            (string) $this->materials()->count(),
            (string) $this->repairPoints()->count(),
        ]));
    }

    protected static function booted(): void
    {
        static::saved(function (Tiket $tiket): void {
            \App\Events\TicketUpdated::broadcastSafely($tiket->id);
        });
    }
}
