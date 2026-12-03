<?php

namespace App\Services;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class ChatService
{
    /** @param array{body?: string|null} $data */
    public function send(User $sender, User $receiver, array $data, ?UploadedFile $image = null): Message
    {
        return Message::create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'body' => $data['body'] ?? null,
            'image' => $image?->store('chat', 'public'),
        ]);
    }
}
