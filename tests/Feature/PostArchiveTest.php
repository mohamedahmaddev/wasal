<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Taking a post off the profile without deleting it. */
class PostArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_archiving_takes_the_post_off_the_profile_and_keeps_it_in_the_archive(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست قديم مش عايزه على البروفايل']);

        $this->actingAs($me)->post(route('posts.archive', $post->id))->assertRedirect();
        $this->assertNotNull($post->fresh()->archived_at);

        // Off the profile, out of the feed, out of explore and out of search.
        $this->actingAs($me)->get(route('profile.show', $me))->assertOk()->assertDontSee('بوست قديم مش عايزه على البروفايل');
        $this->actingAs($me)->get('/')->assertOk()->assertDontSee('بوست قديم مش عايزه على البروفايل');
        $this->actingAs($me)->get('/explore')->assertOk()->assertDontSee('بوست قديم مش عايزه على البروفايل');

        // Still mine, on the archive page.
        $this->actingAs($me)->get(route('archive'))->assertOk()->assertSee('بوست قديم مش عايزه على البروفايل');
    }

    public function test_restoring_brings_the_post_back(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'هيرجع تاني']);

        $this->actingAs($me)->post(route('posts.archive', $post->id))->assertRedirect();
        $this->actingAs($me)->post(route('posts.archive', $post->id))->assertRedirect();
        $this->assertNull($post->fresh()->archived_at);

        $this->actingAs($me)->get(route('profile.show', $me))->assertOk()->assertSee('هيرجع تاني');
    }

    public function test_the_app_can_archive_list_and_restore(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'من التطبيق']);
        $h = $this->headers($me);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$post->id.'/archive')->assertOk()->assertJsonPath('archived', true);

        $rows = $this->withHeaders($h)->getJson('/api/v1/posts/archive')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('من التطبيق', $rows[0]['body']);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$post->id.'/archive')->assertOk()->assertJsonPath('archived', false);
        $this->assertCount(0, $this->withHeaders($h)->getJson('/api/v1/posts/archive')->json('data'));
    }

    public function test_only_my_own_post_can_be_archived(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirs = Post::create(['user_id' => $other->id, 'body' => 'بتاع غيري']);

        $this->actingAs($me)->post(route('posts.archive', $theirs->id))->assertForbidden();
        $this->withHeaders($this->headers($me))->postJson('/api/v1/posts/'.$theirs->id.'/archive')->assertForbidden();
        $this->assertNull($theirs->fresh()->archived_at);

        // A repost is not a post of mine to hide away.
        $mine = Post::create(['user_id' => $me->id, 'body' => '', 'repost_of_id' => $theirs->id]);
        $this->actingAs($me)->post(route('posts.archive', $mine->id))->assertForbidden();
    }

    public function test_an_archived_post_is_gone_for_everyone_else_and_still_in_my_data(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'سري من البروفايل']);

        $this->actingAs($me)->post(route('posts.archive', $post->id))->assertRedirect();

        // Even its own page is closed: an archived post is not public any more.
        $this->actingAs($other)->get(route('posts.show', $post->id))->assertNotFound();
        $this->actingAs($me)->get(route('posts.show', $post->id))->assertNotFound();

        // But the copy of my data still has it, and closing the account still deletes it.
        $this->actingAs($me)->get(route('settings.export'))->assertOk()->assertSee('سري من البروفايل');
        $this->assertSame(1, Post::withArchived()->where('user_id', $me->id)->count());
    }
}
