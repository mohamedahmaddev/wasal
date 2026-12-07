<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The profile counts open a list on the web. The app showed the numbers with
 * nothing behind them, so these two endpoints give the phone the same lists.
 */
class ApiConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_followers_and_following_are_listed_for_a_profile(): void
    {
        $me = User::factory()->create();
        $target = User::factory()->create(['name' => 'Target Person']);
        $follower = User::factory()->create(['name' => 'Follower One']);
        $followed = User::factory()->create(['name' => 'Followed One']);

        $follower->following()->attach($target->id);
        $target->following()->attach($followed->id);

        $followers = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/users/'.$target->username.'/followers')
            ->assertOk()
            ->json();

        $this->assertSame(1, $followers['total']);
        $this->assertCount(1, $followers['users']);
        $this->assertSame($follower->username, $followers['users'][0]['username']);

        $following = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/users/'.$target->username.'/following')
            ->assertOk()
            ->json();

        $this->assertCount(1, $following['users']);
        $this->assertSame($followed->username, $following['users'][0]['username']);
    }

    public function test_a_blocked_person_is_not_in_the_list_and_a_blocked_pair_gets_404(): void
    {
        $me = User::factory()->create();
        $target = User::factory()->create();
        $enemy = User::factory()->create();

        $enemy->following()->attach($target->id);
        $me->blockedUsers()->attach($enemy->id);

        $res = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/users/'.$target->username.'/followers')
            ->assertOk()
            ->json();

        $this->assertSame([], $res['users']);

        $target->blockedUsers()->attach($me->id);

        $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/users/'.$target->username.'/followers')
            ->assertNotFound();
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $target = User::factory()->create();

        $this->getJson('/api/v1/users/'.$target->username.'/followers')->assertUnauthorized();
    }
}
