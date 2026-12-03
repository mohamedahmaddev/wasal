<?php

namespace App\Repositories\Eloquent;

use App\Models\Story;
use App\Models\User;
use App\Repositories\Contracts\StoryRepositoryInterface;
use Illuminate\Support\Collection;

class StoryRepository implements StoryRepositoryInterface
{
    public function create(User $author, array $attributes): Story
    {
        return $author->stories()->create($attributes);
    }

    public function delete(Story $story): void
    {
        $story->delete();
    }

    public function activeForUsers(array $userIds): Collection
    {
        return Story::with('user')->active()->whereIn('user_id', $userIds)->latest()->get();
    }

    public function archivedFor(User $user): Collection
    {
        return $user->stories()->archived()->latest()->get();
    }

    public function activeFor(User $user): Collection
    {
        return $user->stories()->active()->oldest()->get();
    }
}
