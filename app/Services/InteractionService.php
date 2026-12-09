<?php

namespace App\Services;

use App\Events\PostEngagement;
use App\Events\ReactionGiven;
use App\Events\PostLiked;
use App\Events\FollowRequestAccepted;
use App\Events\FollowRequested;
use App\Events\UserFollowed;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

    /**
     * Adds, changes or removes one person's reaction to a post or a comment.
     * Tapping the same emoji again removes it, like every other social app.
     *
     * @return array{counts: array<string,int>, total: int, mine: ?string, people: array<int, array<string, mixed>>}
     */
    public function toggleReaction(\Illuminate\Database\Eloquent\Model $target, User $user, string $emoji): array
    {
        $existing = $target->reactions()->where('user_id', $user->id)->first();

        if ($existing !== null && $existing->emoji === $emoji) {
            $existing->delete();
        } elseif ($existing !== null) {
            $existing->update(['emoji' => $emoji]);
        } else {
            $target->reactions()->create(['user_id' => $user->id, 'emoji' => $emoji]);

            // Only a brand new reaction tells the author; taking one back or
            // switching emoji is the same person again and would just be noise.
            ReactionGiven::dispatch($target, $user, $emoji);
        }

        if ($target instanceof Post) {
            PostEngagement::dispatch($target->id, $user->id);
        }

        return \App\Support\ReactionSummary::for($target->load('reactions.user'), $user);
    }

    /**
     * @return string 'following' when the follow went through, 'requested' when the
     *                account is private and the request is now pending, 'none' when
     *                the follow or a pending request was cancelled
     */
    public function toggleFollow(User $follower, User $target): string
    {
        $state = $this->users->toggleFollow($follower, $target);

        Cache::forget("suggest_ids:{$follower->id}");

        if ($state === 'following') {
            UserFollowed::dispatch($follower, $target);
        }

        if ($state === 'requested') {
            FollowRequested::dispatch($follower, $target);
        }

        return $state;
    }

    /** The owner of a private account lets a pending request in. */
    public function acceptFollowRequest(User $owner, User $requester): bool
    {
        if (! $owner->followRequests()->where('users.id', $requester->id)->exists()) {
            return false;
        }

        DB::transaction(function () use ($owner, $requester) {
            $owner->followRequests()->detach($requester->id);

            if (! $requester->isFollowing($owner)) {
                $requester->following()->attach($owner->id);
            }
        });

        Cache::forget("suggest_ids:{$requester->id}");

        FollowRequestAccepted::dispatch($owner, $requester);

        return true;
    }

    /** The owner of a private account turns a pending request down. */
    public function rejectFollowRequest(User $owner, User $requester): bool
    {
        return $owner->followRequests()->detach($requester->id) > 0;
    }
}
