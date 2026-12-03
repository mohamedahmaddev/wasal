<?php

namespace App\Services;

use App\Models\Message;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;
use Illuminate\Http\UploadedFile;

class ChatService
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private MediaService $media,
    ) {}

    /** @param array{body?: string|null} $data */
    public function send(User $sender, User $receiver, array $data, ?UploadedFile $image = null): Message
    {
        return $this->messages->create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'body' => $data['body'] ?? null,
            'image' => $this->media->store($image, 'chat'),
        ]);
    }
}
