<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketChronologyRead extends Model
{
    public $timestamps = false;

    protected $table = 'ticket_chronology_reads';

    protected $fillable = [
        'chronology_id',
        'user_id',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function chronology(): BelongsTo
    {
        return $this->belongsTo(TicketChronology::class, 'chronology_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
