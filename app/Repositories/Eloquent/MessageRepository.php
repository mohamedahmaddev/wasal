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

    /** Messages between two people that $a has not deleted for themselves. */
    private function between(User $a, User $b)
    {
        return Message::query()
            ->where(function ($q) use ($a, $b) {
                $q->where(fn ($m) => $m->where('sender_id', $a->id)->where('receiver_id', $b->id)->where('hidden_for_sender', false))
                    ->orWhere(fn ($m) => $m->where('sender_id', $b->id)->where('receiver_id', $a->id)->where('hidden_for_receiver', false));
            });
    }

    public function conversation(User $a, User $b, int $limit = 200): Collection
    {
        return $this->between($a, $b)->with(['sender', 'reactions', 'replyTo'])->oldest('id')->limit($limit)->get();
    }

    /**
     * The newest $limit messages, oldest first, plus whether older ones exist.
     * Keeps the first paint small so a chat opens without waiting on history.
     *
     * @return array{0: Collection, 1: bool}
     */
    public function conversationPage(User $a, User $b, int $limit = 30, ?int $beforeId = null): array
    {
        $q = $this->between($a, $b)->with(['sender', 'reactions', 'replyTo']);
        if ($beforeId) {
            $q->where('id', '<', $beforeId);
        }
        $rows = $q->latest('id')->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;

        return [$rows->take($limit)->reverse()->values(), $hasMore];
    }

    public function after(User $a, User $b, int $afterId): Collection
    {
        return $this->between($a, $b)->with(['sender', 'reactions', 'replyTo'])->where('id', '>', $afterId)->oldest('id')->get();
    }

    /** Older messages that changed (reaction, delete, read receipt) since a time. */
    public function changedSince(User $a, User $b, int $uptoId, \Carbon\CarbonInterface $since): Collection
    {
        return $this->between($a, $b)->with(['sender', 'reactions', 'replyTo'])
            ->where('id', '<=', $uptoId)->where('updated_at', '>=', $since)->oldest('id')->get();
    }

    public function search(User $a, User $b, string $q, int $limit = 40): Collection
    {
        // Wildcards inside the search text are treated as spaces: a person
        // typing % should search for it, not match the whole conversation.
        $needle = trim(str_replace(['%', '_'], ' ', $q));

        if ($needle === '') {
            return collect();
        }

        return $this->between($a, $b)
            ->whereLike('body', '%'.$needle.'%')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function hasConversation(User $a, User $b): bool
    {
        return Message::where(fn ($q) => $q->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $b->id)->where('receiver_id', $a->id))
            ->exists();
    }

    public function lastBetween(User $a, User $b): ?Message
    {
        return $this->between($a, $b)->latest('id')->first();
    }

    public function markRead(User $from, User $to): int
    {
        return Message::where('sender_id', $from->id)
            ->where('receiver_id', $to->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function unreadCountFor(User $user): int
    {
        // Muted conversations stay out of the badge; they are still in the list.
        return Message::where('receiver_id', $user->id)->whereNull('read_at')
            ->whereNotIn('sender_id', \App\Models\ChatMute::idsFor($user))
            ->count();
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
