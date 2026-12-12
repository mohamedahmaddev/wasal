<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    /** The author, or whoever runs the group or page the post sits in. */
    public function delete(User $user, Post $post): bool
    {
        return $user->id === $post->user_id || $post->moderatedBy($user);
    }

    /** A pin is the author's choice, for their own original post on their own profile. */
    public function pin(User $user, Post $post): bool
    {
        return $user->id === $post->user_id && $post->repost_of_id === null
            && $post->group_id === null && $post->page_id === null;
    }
}
