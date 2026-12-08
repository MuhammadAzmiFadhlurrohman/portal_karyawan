<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $tiketId,
        public string $stateHash = '',
    ) {}

    public static function broadcastSafely(int $tiketId, string $stateHash = ''): void
    {
        try {
            if (config('broadcasting.default') === 'reverb' && ! empty(config('broadcasting.connections.reverb.key'))) {
                self::dispatch($tiketId, $stateHash);
            }
        } catch (\Throwable) {
            // Never fail a ticket mutation if Reverb is temporarily unreachable
        }
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('ticket.' . $this->tiketId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ticket.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tiket_id' => $this->tiketId,
            'state_hash' => $this->stateHash,
        ];
    }
}
