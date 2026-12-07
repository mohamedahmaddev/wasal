<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The web search page has always returned groups and pages. The API behind the
 * app returned only people, posts and hashtags, so something he created in the
 * app could not be found again from the app.
 */
class ApiSearchParityTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_search_returns_groups_and_pages_like_the_web_does(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();

        $group = Group::create(['name' => 'وصال مطورين', 'slug' => 'wasal-devs', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $page = Page::create(['name' => 'وصال نيوز', 'slug' => 'wasal-news', 'category' => 'general', 'owner_id' => $owner->id]);

        $res = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/search?q='.urlencode('وصال'))
            ->assertOk()
            ->json();

        $this->assertCount(1, $res['groups']);
        $this->assertSame($group->slug, $res['groups'][0]['slug']);
        $this->assertSame('وصال مطورين', $res['groups'][0]['name']);
        $this->assertSame(0, $res['groups'][0]['members']);

        $this->assertCount(1, $res['pages']);
        $this->assertSame($page->slug, $res['pages'][0]['slug']);
        $this->assertSame('general', $res['pages'][0]['category']);
    }

    public function test_a_short_query_keeps_the_same_shape_so_the_app_does_not_break(): void
    {
        $me = User::factory()->create();

        $res = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/search?q=a')
            ->assertOk()
            ->json();

        foreach (['users', 'posts', 'hashtags', 'groups', 'pages'] as $key) {
            $this->assertArrayHasKey($key, $res);
            $this->assertSame([], $res[$key]);
        }
    }

    public function test_blocked_people_do_not_show_up_but_groups_still_do(): void
    {
        $me = User::factory()->create();
        $enemy = User::factory()->create(['name' => 'Hidden Person']);
        $owner = User::factory()->create();

        $me->blockedUsers()->attach($enemy->id);
        Group::create(['name' => 'Hidden Person fan club', 'slug' => 'fan-club', 'privacy' => 'public', 'owner_id' => $owner->id]);

        $res = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/search?q='.urlencode('Hidden'))
            ->assertOk()
            ->json();

        $this->assertSame([], $res['users']);
        $this->assertCount(1, $res['groups']);
    }
}
