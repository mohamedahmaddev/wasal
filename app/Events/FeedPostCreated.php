<?php

namespace App\Events;

use App\Models\Post;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A new post exists, so open feeds can offer a refresh instead of waiting for a reload. */
class FeedPostCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Post $post) {}

    public function broadcastOn(): Channel
    {
        return new Channel('feed');
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'post_id' => $this->post->id,
            'author_id' => $this->post->user_id,
        ];
    }
}
