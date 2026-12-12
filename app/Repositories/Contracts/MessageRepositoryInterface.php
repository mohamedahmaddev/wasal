<?php

namespace App\Repositories\Contracts;

use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;

interface MessageRepositoryInterface
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Message;

    public function conversationPage(User $a, User $b, int $limit = 30, ?int $beforeId = null): array;

    public function conversation(User $a, User $b, int $limit = 200): Collection;

    public function after(User $a, User $b, int $afterId): Collection;

    public function changedSince(User $a, User $b, int $uptoId, \Carbon\CarbonInterface $since): Collection;

    /** Messages in this one conversation whose text contains $q, newest first. */
    public function search(User $a, User $b, string $q, int $limit = 40): Collection;

    /** The same search, but across every conversation this person is part of. */
    public function searchAll(User $me, string $q, int $limit = 60): Collection;

    /** The photos and videos shared in one conversation, newest first. */
    public function mediaBetween(User $a, User $b, int $limit = 48, ?int $beforeId = null): Collection;

    public function hasConversation(User $a, User $b): bool;

    public function lastBetween(User $a, User $b): ?Message;

    /** @return int how many messages turned read */
    /** @param  array<int, int>  $partnerIds  @return array<int, Message> */
    public function lastWithEach(User $me, array $partnerIds): array;

    /** @param  array<int, int>  $partnerIds  @return array<int, int> */
    public function unreadCountsFrom(User $me, array $partnerIds): array;

    public function markRead(User $from, User $to): int;

    public function unreadCountFor(User $user): int;

    public function unreadFrom(User $from, User $to): int;

    /** @return Collection<int, int> */
    public function partnerIds(User $user): Collection;
}
