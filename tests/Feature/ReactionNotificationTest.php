<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReactionNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reaction_on_a_post_tells_the_owner(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create(['name' => 'سارة أحمد']);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);

        app(InteractionService::class)->toggleReaction($post, $actor, '❤️');

        $notes = $owner->fresh()->notifications;
        $this->assertSame(1, $notes->count());
        $this->assertStringContainsString('سارة أحمد', $notes->first()->data['message']);
        $this->assertStringContainsString('❤️', $notes->first()->data['message']);
        $this->assertSame(route('posts.show', $post, false), $notes->first()->data['url']);
    }

    public function test_a_reaction_on_a_comment_tells_the_comment_author_not_the_post_owner(): void
    {
        $postOwner = User::factory()->create();
        $commenter = User::factory()->create(['name' => 'منى حسن']);
        $actor = User::factory()->create();
        $post = Post::create(['user_id' => $postOwner->id, 'body' => 'بوست']);
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $commenter->id, 'body' => 'تعليق']);

        app(InteractionService::class)->toggleReaction($comment, $actor, '😂');

        $this->assertSame(1, $commenter->fresh()->notifications()->count());
        $this->assertSame(0, $postOwner->fresh()->notifications()->count());
    }

    public function test_reacting_to_your_own_post_tells_nobody(): void
    {
        $owner = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);

        app(InteractionService::class)->toggleReaction($post, $owner, '❤️');

        $this->assertSame(0, $owner->fresh()->notifications()->count());
    }

    public function test_taking_a_reaction_back_or_switching_emoji_does_not_notify_again(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);
        $service = app(InteractionService::class);

        $service->toggleReaction($post, $actor, '❤️');
        $service->toggleReaction($post, $actor, '😂');
        $service->toggleReaction($post, $actor, '😂');
        $service->toggleReaction($post, $actor, '❤️');

        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_two_people_reacting_are_two_bells(): void
    {
        $owner = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);
        $service = app(InteractionService::class);

        $service->toggleReaction($post, $first, '❤️');
        $service->toggleReaction($post, $second, '😂');

        $this->assertSame(2, $owner->fresh()->notifications()->count());
    }

}
