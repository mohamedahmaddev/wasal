<?php

namespace App\Listeners;

use App\Events\FeedPostCreated;
use App\Events\NotificationCreated;
use App\Models\User;
use App\Notifications\SocialActivity;
use App\Services\NotificationPrefs;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Someone posted with a tag you follow. Following a topic already brings its
 * posts into the latest feed; this is how you hear about one while you are
 * somewhere else on the site.
 */
class NotifyTopicFollowers implements ShouldQueue
{
    /** A post with ten tags should not ring ten times for the same person. */
    private const TAGS_PER_POST = 3;

    /** Nobody needs a bell full of one very busy tag. */
    private const FOLLOWERS_PER_TAG = 500;

    public function handle(FeedPostCreated $event): void
    {
        $post = $event->post;

        // A group wall or a page wall is not a public topic: its audience is
        // already the people inside it.
        if ($post->group_id !== null || $post->page_id !== null) {
            return;
        }

        $author = $post->user;
        if ($author === null) {
            return;
        }

        $tags = $post->hashtags()->orderBy('id')->limit(self::TAGS_PER_POST)->get();
        if ($tags->isEmpty()) {
            return;
        }

        $url = route('posts.show', $post, false);
        $template = ':name نشر بوست في #:tag';
        $authorBlocks = $author->blockedUserIds();

        foreach ($tags as $tag) {
            $followers = $tag->followers()
                ->where('users.id', '!=', $author->id)
                ->limit(self::FOLLOWERS_PER_TAG)
                ->get();

            foreach ($followers as $follower) {
                $this->tell($follower, $author, $tag->name, $url, $template, $authorBlocks);
            }
        }
    }

    /** @param  \Illuminate\Support\Collection<int, int>  $authorBlocks */
    private function tell(User $follower, User $author, string $tag, string $url, string $template, $authorBlocks): void
    {
        if (NotificationPrefs::isMuted($follower, 'topic')) {
            return;
        }

        // Two people who blocked each other should not hear about each other.
        if ($authorBlocks->contains($follower->id) || $follower->blockedUserIds()->contains($author->id)) {
            return;
        }

        // One bell entry per post per person, even when they follow two of its tags.
        $already = SocialActivity::whereActor(
            SocialActivity::whereUrl(SocialActivity::whereKind($follower->unreadNotifications(), 'topic'), $url),
            $author->id,
        )->exists();

        if ($already) {
            return;
        }

        $vars = ['name' => $author->name, 'tag' => $tag];
        $message = __($template, $vars);

        $follower->notify(new SocialActivity(
            message: $message,
            url: $url,
            kind: 'topic',
            actorId: $author->id,
            template: $template,
            vars: $vars,
        ));

        NotificationCreated::dispatch($follower->id, $message, $url, $follower->unreadNotifications()->count());
    }
}
