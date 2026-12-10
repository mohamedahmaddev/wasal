<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A like or a comment is a door onto the post: it opens only where the page does. */
class InteractionGuardsTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_a_blocked_person_cannot_like_or_comment_on_my_post(): void
    {
        $me = User::factory()->create(['username' => 'guard_owner']);
        $them = User::factory()->create(['username' => 'guard_blocked']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوستي']);
        $me->blockedUsers()->attach($them->id);

        $this->withHeaders($this->headers($them))
            ->postJson('/api/v1/posts/'.$post->id.'/like')
            ->assertStatus(404);

        $this->withHeaders($this->headers($them))
            ->postJson('/api/v1/posts/'.$post->id.'/comments', ['body' => 'كلام'])
            ->assertStatus(404);

        $this->assertSame(0, $post->likes()->count());
        $this->assertSame(0, $post->comments()->count());

        // The same door on the website.
        $this->actingAs($them)->post('/posts/'.$post->id.'/like')->assertStatus(404);
        $this->actingAs($them)->post('/posts/'.$post->id.'/comments', ['body' => 'كلام'])->assertStatus(404);
    }

    public function test_a_stranger_cannot_touch_a_private_accounts_post(): void
    {
        $author = User::factory()->create(['username' => 'guard_private', 'is_private' => true]);
        $stranger = User::factory()->create(['username' => 'guard_stranger']);
        $post = Post::create(['user_id' => $author->id, 'body' => 'ليا أنا']);

        $this->withHeaders($this->headers($stranger))
            ->postJson('/api/v1/posts/'.$post->id.'/like')
            ->assertStatus(403);

        $this->withHeaders($this->headers($stranger))
            ->postJson('/api/v1/posts/'.$post->id.'/comments', ['body' => 'كلام'])
            ->assertStatus(403);

        $this->assertSame(0, $post->likes()->count());
        $this->assertSame(0, $post->comments()->count());
    }

    public function test_the_author_and_a_follower_still_like_and_comment(): void
    {
        $author = User::factory()->create(['username' => 'guard_author']);
        $fan = User::factory()->create(['username' => 'guard_fan']);
        $fan->following()->attach($author->id);
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        $this->withHeaders($this->headers($fan))
            ->postJson('/api/v1/posts/'.$post->id.'/like')
            ->assertOk();

        $this->withHeaders($this->headers($fan))
            ->postJson('/api/v1/posts/'.$post->id.'/comments', ['body' => 'تحفة'])
            ->assertStatus(201);

        $this->withHeaders($this->headers($author))
            ->postJson('/api/v1/posts/'.$post->id.'/comments', ['body' => 'شكرا'])
            ->assertStatus(201);

        $this->assertSame(1, $post->likes()->count());
        $this->assertSame(2, $post->comments()->count());
    }

    public function test_a_blocked_person_cannot_save_or_repost_my_post(): void
    {
        $me = User::factory()->create(['username' => 'guard_saver']);
        $them = User::factory()->create(['username' => 'guard_sneaky']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'حاجة']);
        $them->blockedUsers()->attach($me->id);

        $this->withHeaders($this->headers($them))
            ->postJson('/api/v1/posts/'.$post->id.'/save')
            ->assertStatus(404);

        $this->withHeaders($this->headers($them))
            ->postJson('/api/v1/posts/'.$post->id.'/repost', [])
            ->assertStatus(404);

        $this->assertSame(0, $post->reposts()->count());
    }

    public function test_a_blocked_person_cannot_react_to_a_comment_on_my_post(): void
    {
        $me = User::factory()->create(['username' => 'guard_react_owner']);
        $them = User::factory()->create(['username' => 'guard_react_blocked']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست']);
        $comment = \App\Models\Comment::create(['user_id' => $me->id, 'post_id' => $post->id, 'body' => 'تعليقي']);
        $me->blockedUsers()->attach($them->id);

        $this->withHeaders($this->headers($them))
            ->postJson('/api/v1/posts/'.$post->id.'/comments/'.$comment->id.'/react', ['emoji' => '❤️'])
            ->assertStatus(404);

        $this->actingAs($them)->post('/comments/'.$comment->id.'/react', ['emoji' => '❤️'])->assertStatus(404);

        $this->assertSame(0, $comment->reactions()->count());
    }
}
