<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Post;
use App\Models\User;

/**
 * Everything a person does to a post (like, comment, repost, save, vote) asks
 * this first. A blocked pair, and a stranger at a private account's post, get
 * the same answer the post page gives them: an id alone must never open a door
 * the page keeps shut.
 */
trait GuardsPostInteraction
{
    protected function guardPostInteraction(Post $post, ?User $me): void
    {
        $author = $post->user;

        abort_if($author && $me && ($me->hasBlocked($author) || $author->hasBlocked($me)), 404);
        abort_unless($me && $post->visibleToViewer($me), 403, __('حساب خاص: البوستات دي للمتابعين اللي وافق عليهم بس.'));

        // Liking, saving or passing on a post written in a group or on a page
        // needs the same door the post itself has, or a member could carry a
        // closed group's words out with a repost.
        abort_unless($post->containerAllows($me), 403, __('البوست ده جوه جروب أو صفحة مش مفتوحة.'));
    }
}
