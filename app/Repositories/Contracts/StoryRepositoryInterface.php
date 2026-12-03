<?php

namespace App\Repositories\Contracts;

use App\Models\Story;
use App\Models\User;
use Illuminate\Support\Collection;

interface StoryRepositoryInterface
{
    /** @param array<string, mixed> $attributes */
    public function create(User $author, array $attributes): Story;

    public function delete(Story $story): void;

    public function activeFor(User $user): Collection;

    /** @param array<int, int> $userIds */
    public function activeForUsers(array $userIds): Collection;

    public function archivedFor(User $user): Collection;
}
