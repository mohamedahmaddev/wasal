<?php

namespace App\Observers;

use App\Models\Comment;
use App\Models\Post;
use App\Services\MentionService;

/** Every new post and comment is checked once for @names. */
class MentionObserver
{
    public function __construct(private MentionService $mentions) {}

    public function created(Post|Comment $model): void
    {
        $this->mentions->notify($model);
    }
}
