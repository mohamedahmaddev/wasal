<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Who the site is allowed to put in front of someone: not the blocked, not our test accounts. */
class WhoGetsSuggestedTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_the_mention_dropdown_skips_a_blocked_person(): void
    {
        $me = User::factory()->create(['username' => 'mention_me']);
        $blocked = User::factory()->create(['username' => 'mention_blocked', 'name' => 'سارة']);
        User::factory()->create(['username' => 'mention_ok', 'name' => 'سارة تانية']);
        $me->blockedUsers()->attach($blocked->id);

        $rows = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/mentions?q=سارة')
            ->assertOk()
            ->json('data');

        $usernames = collect($rows)->pluck('username')->all();
        $this->assertContains('mention_ok', $usernames);
        $this->assertNotContains('mention_blocked', $usernames);
    }

    public function test_the_mention_dropdown_skips_a_test_account(): void
    {
        $me = User::factory()->create(['username' => 'mention_me2']);
        User::factory()->create(['username' => 'chatemptyzyz5s', 'name' => 'مريم تجربة', 'email' => 'chatemptyzyz5s@example.com']);
        User::factory()->create(['username' => 'real_maryam', 'name' => 'مريم']);

        $rows = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/mentions?q=مريم')
            ->assertOk()
            ->json('data');

        $usernames = collect($rows)->pluck('username')->all();
        $this->assertContains('real_maryam', $usernames);
        $this->assertNotContains('chatemptyzyz5s', $usernames);
    }

    public function test_search_does_not_hand_back_a_test_account_on_the_web_or_the_api(): void
    {
        $me = User::factory()->create(['username' => 'searcher_one']);
        User::factory()->create(['username' => 'peopsujxh', 'name' => 'مريم تجربة', 'email' => 'peopsujxh@example.com']);
        User::factory()->create(['username' => 'real_one', 'name' => 'مريم حسن']);

        $html = $this->actingAs($me)->get('/search?q=مريم')->assertOk()->getContent();
        $this->assertStringContainsString('real_one', $html);
        $this->assertStringNotContainsString('peopsujxh', $html);

        $rows = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/search?q=مريم')
            ->assertOk()
            ->json('users');

        $usernames = collect($rows)->pluck('username')->all();
        $this->assertContains('real_one', $usernames);
        $this->assertNotContains('peopsujxh', $usernames);
    }
}
