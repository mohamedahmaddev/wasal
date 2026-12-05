<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Every step of a call travels the same way: offer, answer, ICE candidate, and
 * the end. One event with a type keeps the client simple and lets the same
 * payload arrive over the socket or from a poll.
 */
class CallSignal implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @param array<string, mixed> $payload */
    public function __construct(
        public int $toUserId,
        public string $type,
        public array $payload,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('call.'.$this->toUserId)];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['type' => $this->type] + $this->payload;
    }
}
