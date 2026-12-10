<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A profile can be read two ways: what the person just said, and what got the
 * most back. The pinned post stays on top either way, and the media tab is
 * always the pictures in order - sorting pictures by likes answers nothing.
 */
class ProfileSortTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function chatty(User $author, string $body): Post
    {
        $post = Post::create(['user_id' => $author->id, 'body' => $body]);
        // A day apart so "newest" has a clear winner.
        $post->forceFill(['created_at' => now()->subDay()])->save();

        return $post;
    }

    public function test_the_default_order_is_newest_first(): void
    {
        $me = User::factory()->create();
        $older = $this->chatty($me, 'القديم');
        $newer = Post::create(['user_id' => $me->id, 'body' => 'الجديد']);

        Like::create(['post_id' => $older->id, 'user_id' => User::factory()->create()->id]);

        $this->actingAs($me)->get('/@'.$me->username)
            ->assertOk()
            ->assertSee('الجديد')
            ->assertSeeInOrder(['الجديد', 'القديم']);
    }

    public function test_sorting_by_top_puts_the_most_answered_post_first(): void
    {
        $me = User::factory()->create();
        $older = $this->chatty($me, 'القديم');
        $newer = Post::create(['user_id' => $me->id, 'body' => 'الجديد']);

        foreach (range(1, 2) as $_) {
            Like::create(['post_id' => $older->id, 'user_id' => User::factory()->create()->id]);
        }
        Comment::create(['post_id' => $older->id, 'user_id' => User::factory()->create()->id, 'body' => 'رد']);
        Like::create(['post_id' => $newer->id, 'user_id' => User::factory()->create()->id]);

        $this->actingAs($me)->get('/@'.$me->username.'?sort=top')
            ->assertOk()
            ->assertSeeInOrder(['القديم', 'الجديد']);
    }

    public function test_a_pinned_post_leads_the_top_list_too(): void
    {
        $me = User::factory()->create();
        $pinned = $this->chatty($me, 'المثبت');
        $pinned->forceFill(['pinned_at' => now()])->save();

        $loud = Post::create(['user_id' => $me->id, 'body' => 'المشهور']);
        foreach (range(1, 4) as $_) {
            Like::create(['post_id' => $loud->id, 'user_id' => User::factory()->create()->id]);
        }

        $this->actingAs($me)->get('/@'.$me->username.'?sort=top')
            ->assertOk()
            ->assertSeeInOrder(['المثبت', 'المشهور']);
    }

    public function test_a_bad_sort_value_falls_back_to_newest(): void
    {
        $me = User::factory()->create();
        Post::create(['user_id' => $me->id, 'body' => 'بوست']);

        $this->actingAs($me)->get('/@'.$me->username.'?sort=drop%20table')
            ->assertOk()
            ->assertSee('بوست');
    }

    public function test_the_media_tab_stays_in_date_order(): void
    {
        $me = User::factory()->create();
        $old = $this->chatty($me, 'صورة قديمة');
        $old->forceFill(['image' => 'https://example.test/old.jpg'])->save();
        foreach (range(1, 3) as $_) {
            Like::create(['post_id' => $old->id, 'user_id' => User::factory()->create()->id]);
        }
        $fresh = Post::create(['user_id' => $me->id, 'body' => 'صورة جديدة']);
        $fresh->forceFill(['image' => 'https://example.test/new.jpg'])->save();

        $this->actingAs($me)->get('/@'.$me->username.'?tab=media&sort=top')
            ->assertOk()
            ->assertSeeInOrder(['/posts/'.$fresh->id.'"', '/posts/'.$old->id.'"'], false);
    }

    public function test_the_api_reads_the_same_order(): void
    {
        $me = User::factory()->create();
        $older = $this->chatty($me, 'القديم');
        Post::create(['user_id' => $me->id, 'body' => 'الجديد']);
        foreach (range(1, 3) as $_) {
            Like::create(['post_id' => $older->id, 'user_id' => User::factory()->create()->id]);
        }

        $newestFirst = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/users/'.$me->username.'/posts')->json('data');
        $this->assertSame('الجديد', $newestFirst[0]['body']);

        $topFirst = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/users/'.$me->username.'/posts?sort=top')->json('data');
        $this->assertSame('القديم', $topFirst[0]['body']);
    }

    public function test_the_old_api_reads_the_same_order(): void
    {
        $me = User::factory()->create();
        $older = $this->chatty($me, 'القديم');
        Post::create(['user_id' => $me->id, 'body' => 'الجديد']);
        foreach (range(1, 3) as $_) {
            Like::create(['post_id' => $older->id, 'user_id' => User::factory()->create()->id]);
        }

        // The old JSON API reads the signed-in browser session, not a token.
        $topFirst = $this->actingAs($me)
            ->getJson('/api/users/'.$me->username.'/posts?sort=top')->json('data');
        $this->assertSame('القديم', $topFirst[0]['body']);
    }
}
