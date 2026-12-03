<?php

namespace Tests\Feature;

use App\Events\FeedPostCreated;
use App\Events\PostEngagement;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimeEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_post_announces_itself_to_open_feeds(): void
    {
        Event::fake([FeedPostCreated::class]);
        $me = User::factory()->create();

        $this->actingAs($me)->post('/posts', ['body' => 'بوست جديد']);

        Event::assertDispatched(FeedPostCreated::class);
    }

    public function test_a_like_broadcasts_the_new_counts(): void
    {
        Event::fake([PostEngagement::class]);
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/like")->assertOk();

        Event::assertDispatched(PostEngagement::class, fn ($e) => $e->postId === $post->id && $e->actorId === $me->id);
    }

    public function test_a_comment_broadcasts_the_new_counts(): void
    {
        Event::fake([PostEngagement::class]);
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/comments", ['body' => 'تعليق'])->assertOk();

        Event::assertDispatched(PostEngagement::class);
    }

    public function test_the_engagement_payload_carries_the_real_counts(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);
        $post->likes()->create(['user_id' => $me->id]);

        $event = new PostEngagement($post->id, $me->id);

        $this->assertSame(1, $event->likes);
        $this->assertSame(0, $event->comments);
        $this->assertSame('post.'.$post->id, $event->broadcastOn()->name);
        $this->assertSame($me->id, $event->broadcastWith()['actor_id']);
    }
}
