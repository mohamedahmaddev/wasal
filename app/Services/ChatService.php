<?php

namespace App\Services;

use App\Data\SendMessageData;
use App\Events\MessageSent;
use App\Models\Message;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;

class ChatService
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private MediaService $media,
    ) {}

    public function send(User $sender, User $receiver, SendMessageData $data): Message
    {
        $message = $this->messages->create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'body' => $data->body,
            'image' => $this->media->store($data->image, 'chat'),
        ]);

        MessageSent::dispatch($message);

        return $message;
    }
}
