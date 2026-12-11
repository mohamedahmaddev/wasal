<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * How many people opened a post. One count per person per day, so refreshing a
 * page does not inflate it and the number reads as readers, not loads. The
 * author opening their own post is not a reader.
 */
class PostViews
{
    public static function record(Post $post, ?User $viewer): void
    {
        $target = $post->original();

        if ($viewer !== null && $viewer->id === $target->user_id) {
            return;
        }

        $who = $viewer !== null ? 'u'.$viewer->id : 'ip'.substr(hash('sha256', (string) request()->ip()), 0, 16);
        $key = 'post-view:'.$target->id.':'.$who.':'.now()->toDateString();

        // add() only returns true for the first caller, so a reload is free.
        if (! Cache::add($key, 1, now()->addDay())) {
            return;
        }

        // increment() on the model keeps the number the caller is about to show
        // in step with the row, so the page does not read the old count.
        $target->increment('views');

        if ($post->id !== $target->id) {
            $post->views = (int) $target->views;
        }
    }
}
