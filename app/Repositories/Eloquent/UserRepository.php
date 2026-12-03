<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Collection;

class UserRepository implements UserRepositoryInterface
{
    public function suggestionsFor(User $user, int $limit = 4): Collection
    {
        return User::where('id', '!=', $user->id)
            ->whereNotIn('id', $user->following()->pluck('users.id'))
            ->inRandomOrder()->limit($limit)->get();
    }

    public function suggestionIdsFor(User $user, int $limit = 4): array
    {
        return User::where('id', '!=', $user->id)
            ->whereNotIn('id', $user->following()->pluck('users.id'))
            ->inRandomOrder()->limit($limit)->pluck('id')->all();
    }

    public function byIds(array $ids): Collection
    {
        return User::whereIn('id', $ids)->get();
    }

    public function toggleFollow(User $follower, User $target): bool
    {
        if ($follower->isFollowing($target)) {
            $follower->following()->detach($target->id);

            return false;
        }

        $follower->following()->attach($target->id);

        return true;
    }
}
