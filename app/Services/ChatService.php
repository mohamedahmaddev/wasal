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

    /**
     * A double tap on send can post the same message twice before the first
     * reply lands. An identical message from the same sender within a few
     * seconds counts as the same message, not a new one.
     */
    public function recentDuplicate(User $sender, User $receiver, ?string $body, string $kind = 'text'): ?Message
    {
        $body = is_string($body) ? trim($body) : null;

        if ($kind === 'voice') {
            return null;                       // a recording is never a duplicate of a tap
        }

        if ($kind !== 'like' && ($body === null || $body === '')) {
            return null;
        }

        return Message::query()
            ->where('sender_id', $sender->id)
            ->where('receiver_id', $receiver->id)
            ->where('kind', $kind)
            ->when($body === null, fn ($q) => $q->whereNull('body'), fn ($q) => $q->where('body', $body))
            ->where('created_at', '>=', now()->subSeconds(5))
            ->latest('id')
            ->first();
    }

    public function byClientId(User $sender, string $clientId): ?Message
    {
        return Message::query()->where('sender_id', $sender->id)->where('client_id', $clientId)->first();
    }

    public function send(User $sender, User $receiver, SendMessageData $data): Message
    {
        // A reply can only quote a message from this same conversation.
        $replyId = $data->replyToId;
        if ($replyId) {
            $quoted = Message::query()->find($replyId);
            $inThread = $quoted && (
                ($quoted->sender_id === $sender->id && $quoted->receiver_id === $receiver->id)
                || ($quoted->sender_id === $receiver->id && $quoted->receiver_id === $sender->id)
            );
            $replyId = $inThread ? $quoted->id : null;
        }

        $message = $this->messages->create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'body' => $data->kind === 'text' ? $data->body : null,
            'kind' => $data->kind,
            'client_id' => $data->clientId,
            'reply_to_id' => $replyId,
            'forwarded_from_id' => $data->forwardedFromId,
            'image' => $this->media->store($data->image, 'chat'),
            'video' => $this->media->store($data->video, 'chat/video'),
            'audio' => $this->media->store($data->audio, 'chat/voice'),
        ]);

        // The message is already saved at this point. A socket server that is
        // down or slow must never turn a delivered message into an error page;
        // the receiver still gets it from the poller.
        try {
            MessageSent::dispatch($message);
        } catch (\Throwable $e) {
            report($e);
        }

        return $message;
    }
}
