<?php

namespace App\Repositories\Eloquent;

use App\Models\Message;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;
use Illuminate\Support\Collection;

class MessageRepository implements MessageRepositoryInterface
{
    public function create(array $attributes): Message
    {
        return Message::create($attributes);
    }

    public function conversation(User $a, User $b, int $limit = 200): Collection
    {
        return Message::with('sender')
            ->where(fn ($q) => $q->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $b->id)->where('receiver_id', $a->id))
            ->oldest()->limit($limit)->get();
    }

    public function after(User $a, User $b, int $afterId): Collection
    {
        return Message::with('sender')
            ->where('id', '>', $afterId)
            ->where(fn ($q) => $q->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('id', '>', $afterId)->where('sender_id', $b->id)->where('receiver_id', $a->id))
            ->oldest()->get();
    }

    public function hasConversation(User $a, User $b): bool
    {
        return Message::where(fn ($q) => $q->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $b->id)->where('receiver_id', $a->id))
            ->exists();
    }

    public function lastBetween(User $a, User $b): ?Message
    {
        return Message::where(fn ($q) => $q->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $b->id)->where('receiver_id', $a->id))
            ->latest()->first();
    }

    public function markRead(User $from, User $to): void
    {
        Message::where('sender_id', $from->id)
            ->where('receiver_id', $to->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function unreadCountFor(User $user): int
    {
        return Message::where('receiver_id', $user->id)->whereNull('read_at')->count();
    }

    public function unreadFrom(User $from, User $to): int
    {
        return Message::where('sender_id', $from->id)
            ->where('receiver_id', $to->id)
            ->whereNull('read_at')
            ->count();
    }

    public function partnerIds(User $user): Collection
    {
        return Message::where('sender_id', $user->id)->pluck('receiver_id')
            ->merge(Message::where('receiver_id', $user->id)->pluck('sender_id'))
            ->unique()->values();
    }
}
