<?php

namespace App\Services;

use App\Events\PostEngagement;
use App\Events\PostLiked;
use App\Events\UserFollowed;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Cache;

class InteractionService
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private UserRepositoryInterface $users,
    ) {}

    /** @return bool true when the like was added, false when it was removed */
    public function toggleLike(Post $post, User $user): bool
    {
        $liked = $this->posts->toggleLike($post, $user);

        if ($liked) {
            PostLiked::dispatch($post, $user);
        }

        PostEngagement::dispatch($post->id, $user->id);

        return $liked;
    }

    /** @return bool true when followed, false when unfollowed */
    public function toggleFollow(User $follower, User $target): bool
    {
        $following = $this->users->toggleFollow($follower, $target);

        Cache::forget("suggest_ids:{$follower->id}");

        if ($following) {
            UserFollowed::dispatch($follower, $target);
        }

        return $following;
    }
}
