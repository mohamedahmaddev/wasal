<?php

namespace App\Listeners;

use App\Events\CommentPosted;
use App\Events\PostLiked;
use App\Events\PostReposted;
use App\Events\UserFollowed;
use App\Events\NotificationCreated;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Turns domain events into the database notifications users see in the bell.
 * Kept out of controllers so the interaction itself stays a single service call.
 * Queued on the database driver; the container entrypoint runs a worker next to
 * the web server, so nothing has to wait for the notification to be written.
 */
class SendSocialNotification implements ShouldQueue
{
    public function handle(PostLiked|CommentPosted|PostReposted|UserFollowed $event): void
    {
        match (true) {
            $event instanceof PostLiked => $this->notify(
                $event->post->user, $event->actor,
                __(':name عمل لايك للبوست بتاعك ❤️', ['name' => $event->actor->name]),
                route('posts.show', $event->post, false),
            ),
            $event instanceof CommentPosted => $this->notify(
                $event->comment->post->user, $event->actor,
                __(':name علّق على البوست بتاعك 💬', ['name' => $event->actor->name]),
                route('posts.show', $event->comment->post, false),
            ),
            $event instanceof PostReposted => $this->notify(
                $event->post->user, $event->actor,
                __(':name عمل ريبوست للبوست بتاعك 🔁', ['name' => $event->actor->name]),
                route('posts.show', $event->post, false),
            ),
            $event instanceof UserFollowed => $this->notify(
                $event->followed, $event->follower,
                __(':name بدأ يتابعك ✨', ['name' => $event->follower->name]),
                route('profile.show', $event->follower, false),
            ),
        };
    }

    private function notify(User $owner, User $actor, string $message, string $url): void
    {
        if ($owner->id === $actor->id) {
            return;
        }

        $owner->notify(new SocialActivity(message: $message, url: $url));

        NotificationCreated::dispatch($owner->id, $message, $url, $owner->unreadNotifications()->count());
    }
}
