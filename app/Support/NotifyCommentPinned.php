<?php

namespace App\Support;

use App\Events\NotificationCreated;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialActivity;

/** "Your comment got pinned": one place, so the website and the API agree. */
class NotifyCommentPinned
{
    public static function send(Post $post, Comment $comment, User $pinner): void
    {
        $author = $comment->user;

        if ($author === null || $author->id === $pinner->id) {
            return;
        }

        $message = __(':name ثبّت تعليقك 📌', ['name' => $pinner->name]);
        $url = route('posts.show', $post, false);

        $author->notify(new SocialActivity(message: $message, url: $url));

        NotificationCreated::dispatch($author->id, $message, $url, $author->unreadNotifications()->count());
    }
}
