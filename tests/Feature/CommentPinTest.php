<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentPinTest extends TestCase
{
    use RefreshDatabase;

    private function thread(): array
    {
        $owner = User::factory()->create(['username' => 'owner_pin']);
        $guest = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara_pin']);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست للتعليقات']);
        $first = Comment::create(['post_id' => $post->id, 'user_id' => $guest->id, 'body' => 'أول تعليق']);
        $second = Comment::create(['post_id' => $post->id, 'user_id' => $guest->id, 'body' => 'تاني تعليق']);

        return [$owner, $guest, $post, $first, $second];
    }

    /** The app talks to the API with a bearer token, not a session. */
    private function asApp(User $user): array
    {
        [, $plain] = \App\Models\ApiToken::issue($user);

        return ['Authorization' => "Bearer $plain"];
    }

    public function test_the_post_owner_pins_a_comment_and_it_leads_the_thread(): void
    {
        [$owner, $guest, $post, $first, $second] = $this->thread();

        $this->actingAs($owner)->post(route('comments.pin', $second))->assertRedirect();
        $this->assertNotNull($second->fresh()->pinned_at);

        // The pinned comment shows above the older one, with its badge.
        $html = $this->actingAs($guest)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertLessThan(mb_strpos($html, 'أول تعليق'), mb_strpos($html, 'تاني تعليق'));
        $this->assertStringContainsString('مثبت', $html);

        // Only one comment stays pinned per post.
        $this->actingAs($owner)->post(route('comments.pin', $first))->assertRedirect();
        $this->assertNotNull($first->fresh()->pinned_at);
        $this->assertNull($second->fresh()->pinned_at);

        // A second tap on the same comment takes the pin off.
        $this->actingAs($owner)->post(route('comments.pin', $first))->assertRedirect();
        $this->assertNull($first->fresh()->pinned_at);
    }

    public function test_only_the_post_owner_pins(): void
    {
        [$owner, $guest, $post, $first] = $this->thread();

        $this->actingAs($guest)->post(route('comments.pin', $first))->assertForbidden();
        $this->assertNull($first->fresh()->pinned_at);
    }

    public function test_the_app_pins_through_the_api(): void
    {
        [$owner, $guest, $post, $first, $second] = $this->thread();

        $this->withHeaders($this->asApp($owner))->postJson("/api/v1/comments/{$second->id}/pin")
            ->assertOk()
            ->assertJsonPath('pinned', true)
            ->assertJsonPath('data.pinned', true);

        $rows = $this->withHeaders($this->asApp($guest))->getJson("/api/v1/posts/{$post->id}/comments")
            ->assertOk()
            ->json('data');

        $this->assertSame($second->id, $rows[0]['id']);
        $this->assertTrue($rows[0]['pinned']);

        $this->withHeaders($this->asApp($guest))->postJson("/api/v1/comments/{$first->id}/pin")->assertForbidden();
    }

    public function test_a_reply_cannot_be_pinned(): void
    {
        [$owner, $guest, $post, $first] = $this->thread();
        $reply = Comment::create(['post_id' => $post->id, 'user_id' => $guest->id, 'parent_id' => $first->id, 'body' => 'رد']);

        $this->withHeaders($this->asApp($owner))->postJson("/api/v1/comments/{$reply->id}/pin")->assertStatus(422);
    }

    public function test_pinning_tells_the_comment_author_once(): void
    {
        [$owner, $guest, $post, $first] = $this->thread();

        $this->actingAs($owner)->post(route('comments.pin', $first))->assertRedirect();

        $notes = $guest->fresh()->notifications;
        $this->assertSame(1, $notes->count());
        $this->assertStringContainsString('ثبّت تعليقك', $notes->first()->data['message']);

        // Taking the pin off says nothing, and pinning my own comment says nothing either.
        $this->actingAs($owner)->post(route('comments.pin', $first))->assertRedirect();
        $this->assertSame(1, $guest->fresh()->notifications()->count());

        $mine = Comment::create(['post_id' => $post->id, 'user_id' => $owner->id, 'body' => 'تعليقي أنا']);
        $this->actingAs($owner)->post(route('comments.pin', $mine))->assertRedirect();
        $this->assertSame(0, $owner->fresh()->notifications()->count());
    }
}
