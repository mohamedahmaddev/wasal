<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Collection;

class UserRepository implements UserRepositoryInterface
{
    public function suggestionsFor(User $user, int $limit = 4): Collection
    {
        return $this->suggestible($user)->limit($limit)->get();
    }

    public function suggestionIdsFor(User $user, int $limit = 4): array
    {
        return $this->suggestible($user)->limit($limit)->pluck('id')->all();
    }

    /**
     * People worth putting in front of someone: real accounts, not them, not
     * someone they already follow or asked to follow, and nobody blocked in
     * either direction. A blocked person must not come back through a
     * suggestion after the block.
     */
    private function suggestible(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return User::realAccounts()
            ->where('id', '!=', $user->id)
            ->whereNotIn('id', $user->following()->pluck('users.id'))
            ->whereNotIn('id', $user->sentFollowRequests()->pluck('users.id'))
            ->whereNotIn('id', $user->blockedUserIds())
            ->inRandomOrder();
    }

    public function byIds(array $ids): Collection
    {
        return User::whereIn('id', $ids)->get();
    }

    /**
     * A public account is followed straight away. A private one gets a pending
     * request instead, and asking twice cancels the request.
     *
     * @return string 'following' | 'requested' | 'none'
     */
    public function toggleFollow(User $follower, User $target): string
    {
        if ($follower->isFollowing($target)) {
            $follower->following()->detach($target->id);
            $follower->sentFollowRequests()->detach($target->id);

            return 'none';
        }

        if ($target->is_private) {
            if ($follower->sentFollowRequests()->where('users.id', $target->id)->exists()) {
                $follower->sentFollowRequests()->detach($target->id);

                return 'none';
            }

            $follower->sentFollowRequests()->attach($target->id);

            return 'requested';
        }

        $follower->following()->attach($target->id);

        return 'following';
    }
}
