<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    // Sent on the request itself, not through the queue: a chat message that
    // waits for a worker is no longer realtime, and the broadcast is one small
    // HTTP call to Reverb.

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('chat.'.$this->message->receiver_id),
            new PrivateChannel('chat.'.$this->message->sender_id),
        ];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'sender_id' => $this->message->sender_id,
            'receiver_id' => $this->message->receiver_id,
            'receiver_unread' => Message::where('receiver_id', $this->message->receiver_id)->whereNull('read_at')->count(),
            'body' => $this->message->body,
            'image' => $this->message->imageUrl(),
            'created_at' => $this->message->created_at?->toIso8601String(),
            'read_at' => $this->message->read_at?->toIso8601String(),
        ];
    }
}
