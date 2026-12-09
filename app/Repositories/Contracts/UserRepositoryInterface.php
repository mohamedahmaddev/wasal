<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use Illuminate\Support\Collection;

interface UserRepositoryInterface
{
    public function suggestionsFor(User $user, int $limit = 4): Collection;

    /** @return array<int, int> */
    public function suggestionIdsFor(User $user, int $limit = 4): array;

    /** @param array<int, int> $ids */
    public function byIds(array $ids): Collection;

    /** @return string 'following' | 'requested' | 'none' */
    public function toggleFollow(User $follower, User $target): string;
}
