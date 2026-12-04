<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\InteractionService;
use App\Services\PostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationOnceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_like_writes_exactly_one_notification(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);

        app(InteractionService::class)->toggleLike($post, $actor);

        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_a_follow_writes_exactly_one_notification(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        app(InteractionService::class)->toggleFollow($a, $b);

        $this->assertSame(1, $b->fresh()->notifications()->count());
    }

    public function test_a_repost_writes_exactly_one_notification(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);

        app(PostService::class)->toggleRepost($actor, $post);

        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }
}
