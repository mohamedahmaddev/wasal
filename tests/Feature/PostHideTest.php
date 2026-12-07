<?php

namespace Tests\Feature;

use App\Models\HiddenPost;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostHideTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_hidden_post_leaves_the_feed_and_comes_back_when_unhidden(): void
    {
        $me = User::factory()->create(['username' => 'hide_me']);
        $friend = User::factory()->create(['username' => 'hide_friend']);
        $me->following()->attach($friend->id);
        $post = Post::create(['user_id' => $friend->id, 'body' => 'بوست هيختفي من الفيد']);

        $this->actingAs($me)->get('/')->assertOk()->assertSee('بوست هيختفي من الفيد');

        $this->actingAs($me)->post(route('posts.hide', $post))->assertRedirect();
        $this->assertDatabaseHas('hidden_posts', ['user_id' => $me->id, 'post_id' => $post->id]);

        $this->actingAs($me)->get('/')->assertOk()->assertDontSee('بوست هيختفي من الفيد');
        $this->actingAs($me)->get(route('posts.show', $post))->assertOk()->assertSee('بوست هيختفي من الفيد');

        // The API feed agrees, and the app's own toggle puts it back.
        [, $plain] = \App\Models\ApiToken::issue($me);
        $app = ['Authorization' => "Bearer $plain"];

        $rows = $this->withHeaders($app)->getJson('/api/v1/feed?sort=latest')->assertOk()->json('data');
        $this->assertEmpty(array_filter($rows, fn ($row) => ($row['id'] ?? null) === $post->id));

        $this->withHeaders($app)->postJson("/api/v1/posts/{$post->id}/hide")->assertOk()->assertJsonPath('hidden', false);
        $this->actingAs($me)->get('/')->assertOk()->assertSee('بوست هيختفي من الفيد');
        $this->assertSame(0, HiddenPost::count());
    }

    public function test_the_button_shows_on_other_peoples_posts_only(): void
    {
        $me = User::factory()->create(['username' => 'hide_owner']);
        $mine = Post::create(['user_id' => $me->id, 'body' => 'بوستي أنا']);

        $this->actingAs($me)->get(route('posts.show', $mine))->assertOk()->assertDontSee('مش مهتم');
    }
}
