<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The website and the app must answer the same question the same way. Each
 * case here asks both sides and compares, so a rule that changes on one side
 * cannot quietly drift away from the other.
 */
class WebAppParityTest extends TestCase
{
    use RefreshDatabase;

    private function web(User $viewer, Post $post): int
    {
        return $this->actingAs($viewer)->get('/posts/'.$post->id)->getStatusCode();
    }

    private function app(User $viewer, Post $post): int
    {
        [, $token] = ApiToken::issue($viewer);
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/posts/'.$post->id)
            ->getStatusCode();
    }

    public function test_a_public_post_opens_on_both_sides(): void
    {
        $author = User::factory()->create();
        $reader = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'عام']);

        $this->assertSame(200, $this->web($reader, $post));
        $this->assertSame(200, $this->app($reader, $post));
    }

    public function test_a_closed_group_post_is_shut_on_both_sides(): void
    {
        $author = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $group = Group::create(['name' => 'جروب', 'slug' => 'parity-closed', 'privacy' => 'private', 'owner_id' => $author->id]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $post = Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'جوه']);

        $this->assertSame(200, $this->web($member, $post), 'member on the site');
        $this->assertSame(200, $this->app($member, $post), 'member in the app');
        $this->assertSame(403, $this->web($outsider, $post), 'outsider on the site');
        $this->assertSame(403, $this->app($outsider, $post), 'outsider in the app');
    }

    public function test_a_private_accounts_post_is_shut_on_both_sides(): void
    {
        $author = User::factory()->create(['is_private' => true]);
        $follower = User::factory()->create();
        $stranger = User::factory()->create();
        $author->followers()->attach($follower->id);

        $post = Post::create(['user_id' => $author->id, 'body' => 'خاص']);

        $this->assertSame(200, $this->web($follower, $post), 'follower on the site');
        $this->assertSame(200, $this->app($follower, $post), 'follower in the app');
        $this->assertSame(403, $this->web($stranger, $post), 'stranger on the site');
        $this->assertSame(403, $this->app($stranger, $post), 'stranger in the app');
    }

    public function test_a_blocked_person_gets_the_same_answer_on_both_sides(): void
    {
        $author = User::factory()->create();
        $blocked = User::factory()->create();
        $author->blockedUsers()->attach($blocked->id);

        $post = Post::create(['user_id' => $author->id, 'body' => 'x']);

        $this->assertSame(404, $this->web($blocked, $post), 'blocked on the site');
        $this->assertSame(404, $this->app($blocked, $post), 'blocked in the app');
    }
}
