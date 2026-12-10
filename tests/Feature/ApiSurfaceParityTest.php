<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The old /api/* names still answer, but they run the same action as their
 * /api/v1 twins. These tests are the proof: for the same person and the same
 * data, both entry points must agree about what is visible.
 */
class ApiSurfaceParityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, int> the ids each surface returned, in order */
    private function feedIds(User $me): array
    {
        [, $token] = ApiToken::issue($me);

        $legacy = $this->actingAs($me)->getJson('/api/posts')->assertOk()->json('data');
        $v1 = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/feed')->assertOk()->json('data');

        $legacyIds = array_map(fn ($p) => $p['id'], $legacy);
        $v1Ids = array_map(fn ($p) => $p['id'], $v1);

        $this->assertSame($v1Ids, $legacyIds, 'both surfaces must return the same posts in the same order');

        return $legacyIds;
    }

    public function test_a_plain_feed_matches_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = Post::create(['user_id' => $me->id, 'body' => 'بتاعي']);
        $theirs = Post::create(['user_id' => $other->id, 'body' => 'بتاعه']);

        $ids = $this->feedIds($me);

        $this->assertContains($mine->id, $ids);
        $this->assertContains($theirs->id, $ids);
    }

    public function test_a_blocked_author_is_hidden_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $post = Post::create(['user_id' => $blocked->id, 'body' => 'مش عايزه']);

        DB::table('blocks')->insert(['blocker_id' => $me->id, 'blocked_id' => $blocked->id]);

        $this->assertNotContains($post->id, $this->feedIds($me));
    }

    public function test_a_muted_author_is_hidden_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $muted = User::factory()->create();
        $post = Post::create(['user_id' => $muted->id, 'body' => 'مكتوم']);

        DB::table('muted_users')->insert(['owner_id' => $me->id, 'muted_id' => $muted->id]);

        $this->assertNotContains($post->id, $this->feedIds($me));
    }

    public function test_a_private_account_is_hidden_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $private = User::factory()->create(['is_private' => true]);
        $post = Post::create(['user_id' => $private->id, 'body' => 'خاص']);

        $this->assertNotContains($post->id, $this->feedIds($me));
    }

    public function test_a_single_post_answers_the_same_way_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $private = User::factory()->create(['is_private' => true]);
        $post = Post::create(['user_id' => $private->id, 'body' => 'خاص']);

        [, $token] = ApiToken::issue($me);

        $legacy = $this->actingAs($me)->getJson('/api/posts/'.$post->id);
        $v1 = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/posts/'.$post->id);

        $this->assertSame($v1->status(), $legacy->status());
        $this->assertSame(403, $legacy->status());
    }

    public function test_a_profile_answers_the_same_way_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'sara_ahmed']);
        Post::create(['user_id' => $other->id, 'body' => 'حاجة']);

        [, $token] = ApiToken::issue($me);

        $legacy = $this->actingAs($me)->getJson('/api/users/sara_ahmed')->assertOk()->json('data');
        $v1 = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/users/sara_ahmed')->assertOk()->json('data');

        $this->assertSame($v1['id'], $legacy['id']);
        $this->assertSame($v1['posts'], $legacy['posts']);
        $this->assertSame($v1['followers'], $legacy['followers']);
    }

    public function test_following_a_page_means_the_same_on_both_surfaces(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $page = Page::create(['name' => 'صفحة', 'slug' => 'safha', 'owner_id' => $owner->id]);

        [, $token] = ApiToken::issue($me);

        // The app follows it.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/pages/safha/follow')
            ->assertOk()
            ->assertJson(['following' => true, 'followers_count' => 1]);

        $this->assertSame(1, $page->followers()->count());

        // The website's own button reads the same state and unfollows it.
        $this->actingAs($me)
            ->postJson(route('pages.follow', $page->slug))
            ->assertOk()
            ->assertJson(['following' => false, 'count' => 0]);

        $this->assertSame(0, $page->followers()->count());

        // And pressing it again on the website follows it once, not twice.
        $this->actingAs($me)->postJson(route('pages.follow', $page->slug))->assertOk();
        $this->actingAs($me)->postJson(route('pages.follow', $page->slug))->assertOk()->assertJson(['following' => false]);
        $this->assertSame(0, $page->followers()->count());
    }
}
