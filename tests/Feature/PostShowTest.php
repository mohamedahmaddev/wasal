<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_post_page_opens_for_a_plain_post(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'بوست #وصال']);

        $this->actingAs($me)->get("/posts/{$post->id}")->assertOk();
    }

    public function test_a_post_page_opens_for_a_post_with_comments_and_likes(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);
        Comment::create(['post_id' => $post->id, 'user_id' => $me->id, 'body' => 'تعليق']);
        $post->likes()->create(['user_id' => $me->id]);

        $this->actingAs($me)->get("/posts/{$post->id}")->assertOk();
    }

    public function test_a_post_page_opens_for_a_repost(): void
    {
        $me = User::factory()->create();
        $original = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'الأصلي']);
        $repost = Post::create(['user_id' => $me->id, 'body' => '', 'repost_of_id' => $original->id]);

        $this->actingAs($me)->get("/posts/{$repost->id}")->assertOk();
    }

    public function test_the_notifications_page_opens_and_its_links_resolve(): void
    {
        $me = User::factory()->create();
        $actor = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوستي']);

        // Stored links are paths now; an old absolute link to another host still
        // has to land on this site.
        $me->notify(new \App\Notifications\SocialActivity('اختبار', route('posts.show', $post, false)));
        $me->notify(new \App\Notifications\SocialActivity('قديم', 'http://localhost:8000'.route('posts.show', $post, false)));

        $page = $this->actingAs($me)->get('/notifications')->assertOk();
        $this->assertStringNotContainsString('localhost:8000/posts', $page->getContent());

        // Every bell entry opens through the read marker, then lands on the post.
        foreach ($me->fresh()->notifications()->pluck('id') as $id) {
            $page->assertSee('href="'.route('notifications.open', $id).'"', false);
            $this->actingAs($me)->get(route('notifications.open', $id))
                ->assertRedirect(route('posts.show', $post, false));
        }

        $this->actingAs($me)->get(route('posts.show', $post))->assertOk();
    }
}
