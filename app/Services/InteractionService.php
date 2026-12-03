<?php

namespace App\Services;

use App\Events\PostLiked;
use App\Events\UserFollowed;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class InteractionService
{
    /** @return bool true when the like was added, false when it was removed */
    public function toggleLike(Post $post, User $user): bool
    {
        $like = $post->likes()->where('user_id', $user->id)->first();

        if ($like) {
            $like->delete();

            return false;
        }

        $post->likes()->create(['user_id' => $user->id]);
        PostLiked::dispatch($post, $user);

        return true;
    }

    /** @return bool true when followed, false when unfollowed */
    public function toggleFollow(User $follower, User $target): bool
    {
        if ($follower->isFollowing($target)) {
            $follower->following()->detach($target->id);
            Cache::forget("suggest:{$follower->id}");

            return false;
        }

        $follower->following()->attach($target->id);
        Cache::forget("suggest:{$follower->id}");
        UserFollowed::dispatch($follower, $target);

        return true;
    }
}
