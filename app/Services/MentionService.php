<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Models\Comment;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialActivity;
use App\Support\Mentions;

/**
 * Turns "@sara_ahmed" in a new post or comment into a bell for Sara.
 *
 * Runs from an observer rather than a controller, because posts are created in
 * several places (the feed, a group, a page, a repost) and a mention should
 * behave the same in all of them.
 */
class MentionService
{
    public function notify(Post|Comment $model): void
    {
        $author = $model->user;
        $post = $model instanceof Post ? $model : $model->post;

        if (! $author || ! $post || ! $model->body) {
            return;
        }

        $people = Mentions::users($model->body, $author);

        if ($people->isEmpty()) {
            return;
        }

        $target = $post->repost_of_id && $post->repostOf ? $post->repostOf : $post;
        $url = route('posts.show', $target, false);

        $message = $model instanceof Post
            ? __(':name ذكرك في بوست 📣', ['name' => $author->name])
            : __(':name ذكرك في تعليق 💬', ['name' => $author->name]);

        $group = $post->group_id ? Group::find($post->group_id) : null;

        foreach ($people as $person) {
            // The post owner already hears about the comment itself, and a
            // second bell for the same comment is noise, not news.
            if ($person->id === $post->user_id) {
                continue;
            }

            if ($person->hasBlocked($author) || $author->hasBlocked($person)) {
                continue;
            }

            // A mention must never hand someone a link they are not allowed to
            // open: a private group stays private, even when named.
            if ($group && $group->privacy !== 'public' && ! $group->isMember($person)) {
                continue;
            }

            $person->notify(new SocialActivity(message: $message, url: $url, kind: 'mention', actorId: $author->id));

            NotificationCreated::dispatch($person->id, $message, $url, $person->unreadNotifications()->count());
        }
    }
}
