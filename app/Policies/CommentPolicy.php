<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    /** The comment author, the post author, or whoever runs the group or page. */
    public function delete(User $user, Comment $comment): bool
    {
        $post = $comment->post;

        return $user->id === $comment->user_id
            || ($post !== null && ($user->id === $post->user_id || $post->moderatedBy($user)));
    }

    /** Only the author edits their own comment. */
    public function update(User $user, Comment $comment): bool
    {
        return $user->id === $comment->user_id;
    }
}
