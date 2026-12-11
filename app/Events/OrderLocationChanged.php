<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Real-time location change for one order, on the PRIVATE channel orders.{id}.location.
 * Only the assigned rider and Customer Care may subscribe (routes/channels.php).
 *
 * kind: live (new live point) | live_state (started / stopped / expired / ended) | pin (shared pin added or verified)
 */
class OrderLocationChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $orderId, public string $kind, public array $payload = []) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('orders.'.$this->orderId.'.location')];
    }

    public function broadcastAs(): string
    {
        return 'location.changed';
    }

    public function broadcastWith(): array
    {
        return ['kind' => $this->kind] + $this->payload;
    }
}
