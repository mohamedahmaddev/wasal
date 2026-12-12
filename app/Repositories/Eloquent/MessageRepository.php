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

    /**
     * The same search, one step wider: the words are looked for in every
     * conversation this person is part of, newest first, and each row is
     * tagged with the person it was said to or by.
     */
    public function searchAll(User $me, string $q, int $limit = 60): Collection
    {
        // Wildcards inside the search text are spaces here too, so typing %
        // cannot pull back every message on the site.
        $needle = trim(str_replace(['%', '_'], ' ', $q));

        if ($needle === '') {
            return collect();
        }

        $blocked = $me->blockedUserIds()->all();

        return Message::query()
            // Only conversations this person is in, and only the sides they kept:
            // a message they deleted for themselves is gone from their search.
            ->where(fn ($m) => $m->where(fn ($x) => $x->where('sender_id', $me->id)->where('hidden_for_sender', false))
                ->orWhere(fn ($x) => $x->where('receiver_id', $me->id)->where('hidden_for_receiver', false)))
            ->whereNull('deleted_at')
            ->when($blocked !== [], fn ($m) => $m->whereNotIn('sender_id', $blocked)->whereNotIn('receiver_id', $blocked))
            // The Arabic letters are matched in one shape, the same way the site
            // search does it: «سارة» finds «ساره».
            ->whereRaw(\App\Support\ArabicSearch::column('body').' like ?', [\App\Support\ArabicSearch::like($needle)])
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The photos and videos one conversation carries, newest first. Deleted
     * messages and voice notes stay out: this is the grid of what was shared.
     */
    public function mediaBetween(User $a, User $b, int $limit = 48, ?int $beforeId = null): Collection
    {
        return $this->between($a, $b)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNotNull('image')->orWhereNotNull('video'))
            ->when($beforeId !== null && $beforeId > 0, fn ($q) => $q->where('id', '<', $beforeId))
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

    /**
     * The newest message with each of these people, keyed by their id.
     *
     * The inbox asked this once per conversation, and the database lives on
     * another server: a screenful of chats was a screenful of round trips. The
     * partner is whichever side of a message is not me, so one grouped query
     * answers for the whole list.
     *
     * @param  array<int, int>  $partnerIds
     * @return array<int, Message>
     */
    public function lastWithEach(User $me, array $partnerIds): array
    {
        if ($partnerIds === []) {
            return [];
        }

        $ids = Message::query()
            ->selectRaw('max(id) as id, case when sender_id = ? then receiver_id else sender_id end as partner_id', [$me->id])
            ->where(function ($q) use ($me) {
                $q->where(fn ($m) => $m->where('sender_id', $me->id)->where('hidden_for_sender', false))
                    ->orWhere(fn ($m) => $m->where('receiver_id', $me->id)->where('hidden_for_receiver', false));
            })
            ->groupBy('partner_id')
            ->pluck('id', 'partner_id')
            ->all();

        if ($ids === []) {
            return [];
        }

        return Message::whereIn('id', array_values($ids))->get()
            ->keyBy(fn (Message $m) => $m->sender_id === $me->id ? $m->receiver_id : $m->sender_id)
            ->all();
    }

    /**
     * Unread messages from each of these people, keyed by their id.
     *
     * @param  array<int, int>  $partnerIds
     * @return array<int, int>
     */
    public function unreadCountsFrom(User $me, array $partnerIds): array
    {
        if ($partnerIds === []) {
            return [];
        }

        return Message::query()
            ->where('receiver_id', $me->id)
            ->whereNull('read_at')
            ->whereIn('sender_id', $partnerIds)
            ->groupBy('sender_id')
            ->selectRaw('sender_id, count(*) as total')
            ->pluck('total', 'sender_id')
            ->map(fn ($n) => (int) $n)
            ->all();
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
