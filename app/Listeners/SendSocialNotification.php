<?php

namespace App\Listeners;

use App\Events\CommentPosted;
use App\Events\FollowRequestAccepted;
use App\Events\FollowRequested;
use App\Events\PostLiked;
use App\Events\PostReposted;
use App\Events\ReactionGiven;
use App\Events\StoryReacted;
use App\Events\UserFollowed;
use App\Models\Comment;
use App\Models\Post;
use App\Events\NotificationCreated;
use App\Models\User;
use App\Notifications\SocialActivity;
use App\Services\NotificationPrefs;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Turns domain events into the database notifications users see in the bell.
 * Kept out of controllers so the interaction itself stays a single service call.
 * Queued on the database driver; the container entrypoint runs a worker next to
 * the web server, so nothing has to wait for the notification to be written.
 */
class SendSocialNotification implements ShouldQueue
{
    public function handle(PostLiked|CommentPosted|PostReposted|UserFollowed|ReactionGiven|StoryReacted|FollowRequested|FollowRequestAccepted $event): void
    {
        match (true) {
            $event instanceof PostLiked => $this->notify(
                $event->post->user, $event->actor,
                ':name عمل لايك للبوست بتاعك ❤️',
                ['name' => $event->actor->name],
                route('posts.show', $event->post, false),
                'like',
            ),
            $event instanceof CommentPosted => $this->comment($event),
            $event instanceof PostReposted => $this->notify(
                $event->post->user, $event->actor,
                ':name عمل ريبوست للبوست بتاعك 🔁',
                ['name' => $event->actor->name],
                route('posts.show', $event->post, false),
                'repost',
            ),
            $event instanceof ReactionGiven => $this->reaction($event),
            $event instanceof StoryReacted => $this->storyReaction($event),
            $event instanceof UserFollowed => $this->notify(
                $event->followed, $event->follower,
                ':name بدأ يتابعك ✨',
                ['name' => $event->follower->name],
                route('profile.show', $event->follower, false),
                'follow',
                $event->follower,
            ),
            $event instanceof FollowRequested => $this->notify(
                $event->owner, $event->requester,
                ':name طلب يتابعك 🔒',
                ['name' => $event->requester->name],
                route('followRequests.index', [], false),
                'follow',
            ),
            $event instanceof FollowRequestAccepted => $this->notify(
                $event->requester, $event->owner,
                ':name قبل طلب المتابعة بتاعك ✅',
                ['name' => $event->owner->name],
                route('profile.show', $event->owner, false),
                'follow',
                $event->owner,
            ),
        };
    }

    private function comment(CommentPosted $event): void
    {
        $comment = $event->comment;
        $url = route('posts.show', $comment->post, false);
        $parentAuthor = $comment->parent?->user;

        if ($parentAuthor) {
            $this->notify($parentAuthor, $event->actor, ':name رد على تعليقك 💬', ['name' => $event->actor->name], $url, 'reply');
        }

        // The post's owner hears about the comment, unless the reply already told them.
        if (! $parentAuthor || $parentAuthor->id !== $comment->post->user_id) {
            $this->notify($comment->post->user, $event->actor, ':name علّق على البوست بتاعك 💬', ['name' => $event->actor->name], $url, 'comment');
        }
    }

    /** An emoji on a post or a comment tells whoever wrote it. */
    private function reaction(ReactionGiven $event): void
    {
        $target = $event->target;
        $vars = ['name' => $event->actor->name, 'emoji' => $event->emoji];

        if ($target instanceof Comment) {
            $author = $target->user;
            $url = $target->post ? route('posts.show', $target->post, false) : null;
            $template = ':name تفاعل :emoji مع تعليقك';
        } elseif ($target instanceof Post) {
            $author = $target->user;
            $url = route('posts.show', $target, false);
            $template = ':name تفاعل :emoji مع البوست بتاعك';
        } else {
            return;
        }

        if ($author === null || $url === null) {
            return;
        }

        $this->notify($author, $event->actor, $template, $vars, $url, 'reaction');
    }

    /** A quick emoji on a story reaches the person who posted it. */
    private function storyReaction(StoryReacted $event): void
    {
        $owner = $event->story->user;
        if ($owner === null) {
            return;
        }

        $this->notify(
            $owner,
            $event->actor,
            ':name تفاعل :emoji مع الستوري بتاعك',
            ['name' => $event->actor->name, 'emoji' => $event->emoji],
            route('stories.show', $owner, false),
            'reaction',
        );
    }

    private function notify(User $owner, User $actor, string $template, array $vars, string $url, string $kind, ?User $linkUser = null): void
    {
        if ($owner->id === $actor->id) {
            return;
        }

        // Muting someone quiets their bell entries too, not just their posts.
        if ($owner->hasMuted($actor)) {
            return;
        }

        // He can turn a whole kind off without losing the rest of the bell.
        if (NotificationPrefs::isMuted($owner, $kind)) {
            return;
        }

        // One bell entry per person per thing: taking a reaction back and putting
        // it on again used to leave two, and the owner cannot tell them apart.
        $already = SocialActivity::whereActor(
            SocialActivity::whereUrl(SocialActivity::whereKind($owner->unreadNotifications(), $kind), $url),
            $actor->id,
        )->exists();

        if ($already) {
            return;
        }

        $message = __($template, $vars);

        $owner->notify(new SocialActivity(
            message: $message,
            url: $url,
            kind: $kind,
            actorId: $actor->id,
            template: $template,
            vars: $vars,
            linkUserId: $linkUser?->id,
        ));

        NotificationCreated::dispatch($owner->id, $message, $url, $owner->unreadNotifications()->count());
    }
}
