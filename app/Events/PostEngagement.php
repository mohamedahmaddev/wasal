<?php

namespace App\Events;

use App\Models\Post;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Live like / comment / repost counts for one post. Anyone looking at that
 * post sees the numbers move without reloading; the actor's own click already
 * updated the button in place, so the page ignores its own event.
 */
class PostEngagement implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $likes;

    public int $comments;

    public int $reposts;

    public function __construct(public int $postId, public int $actorId)
    {
        $post = Post::withCount(['likes', 'comments', 'reposts'])->find($postId);

        $this->likes = $post?->likes_count ?? 0;
        $this->comments = $post?->comments_count ?? 0;
        $this->reposts = $post?->reposts_count ?? 0;
    }

    public function broadcastOn(): Channel
    {
        return new Channel('post.'.$this->postId);
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'post_id' => $this->postId,
            'actor_id' => $this->actorId,
            'likes' => $this->likes,
            'comments' => $this->comments,
            'reposts' => $this->reposts,
        ];
    }
}
