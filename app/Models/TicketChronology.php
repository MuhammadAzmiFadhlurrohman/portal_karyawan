<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TicketChronology extends Model
{
    public $timestamps = false;

    protected $table = 'ticket_chronologies';

    protected $fillable = [
        'tiket_id',
        'reply_to_id',
        'user_id',
        'category',
        'message',
        'photo_path',
        'video_path',
        'latitude',
        'longitude',
        'gps_accuracy',
        'location_address',
        'created_at',
        'read_at',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'gps_accuracy' => 'decimal:2',
        'created_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class, 'tiket_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(TicketChronologyRead::class, 'chronology_id');
    }

    /**
     * Ensure the per-user read tracking table exists (defensive for unmigrated deploys).
     */
    public static function ensureReadsTableExists(): bool
    {
        if (Schema::hasTable('ticket_chronology_reads')) {
            return true;
        }

        try {
            Schema::create('ticket_chronology_reads', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('chronology_id')->constrained('ticket_chronologies')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('read_at')->useCurrent();
                $table->unique(['chronology_id', 'user_id'], 'ticket_chron_reads_unique');
                $table->index('user_id');
            });
            return true;
        } catch (\Throwable) {
            return Schema::hasTable('ticket_chronology_reads');
        }
    }

    /**
     * Record per-user read receipts for all incoming chronologies in a ticket.
     */
    public static function recordReadsForTicket(int $tiketId, int $userId): void
    {
        if (! self::ensureReadsTableExists()) {
            return;
        }

        $unreadIds = self::where('tiket_id', $tiketId)
            ->where('user_id', '!=', $userId)
            ->whereNotIn('id', function ($query) use ($userId): void {
                $query->select('chronology_id')
                    ->from('ticket_chronology_reads')
                    ->where('user_id', $userId);
            })
            ->pluck('id');

        if ($unreadIds->isEmpty()) {
            return;
        }

        $now = now();
        $rows = $unreadIds->map(fn ($cid): array => [
            'chronology_id' => $cid,
            'user_id' => $userId,
            'read_at' => $now,
        ])->all();

        DB::table('ticket_chronology_reads')->insertOrIgnore($rows);
    }

    /**
     * Format readers list for JSON / data-attribute consumption.
     *
     * @return array<int, array{id: int, name: string, badge: string, initials: string, read_at: string}>
     */
    public function formatReaders(): array
    {
        if (! self::ensureReadsTableExists()) {
            return [];
        }

        $reads = $this->relationLoaded('reads')
            ? $this->reads
            : $this->reads()->with('user')->orderBy('read_at')->get();

        return $reads
            ->sortBy('read_at')
            ->filter(fn ($r) => $r->user !== null)
            ->map(function ($r): array {
                $u = $r->user;
                return [
                    'id' => (int) $u->id,
                    'name' => (string) $u->name,
                    'badge' => (string) ($u->chat_badge ?? ($u->division ?: 'Petugas')),
                    'initials' => (string) ($u->initials ?? 'U'),
                    'read_at' => $r->read_at ? $r->read_at->format('d M Y, H:i') . ' WIB' : '-',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Get reliable direct streaming URL for photo attachment across Docker/VPS.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (empty($this->photo_path)) {
            return null;
        }

        try {
            return route('tickets.chronologies.photo', $this);
        } catch (\Throwable $e) {
            return asset('storage/' . $this->photo_path);
        }
    }

    /**
     * Get reliable direct streaming URL for video attachment across Docker/VPS.
     */
    public function getVideoUrlAttribute(): ?string
    {
        if (empty($this->video_path)) {
            return null;
        }

        try {
            return route('tickets.chronologies.video', $this);
        } catch (\Throwable $e) {
            return asset('storage/' . $this->video_path);
        }
    }
}
