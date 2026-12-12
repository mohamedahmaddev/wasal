<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A blocked name is drawn ashen wherever it appears. The feed's own shape said
 * so, but lists built from the shared user resource (event comments, a
 * highlight's author, the settings lists) said nothing, so the app drew them
 * like anyone else.
 */
class ApiGoneFlagTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_a_blocked_follower_is_marked_in_the_settings_list(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $friend = User::factory()->create();

        // Both follow me, so both show up in my own followers list.
        $blocked->following()->attach($me->id);
        $friend->following()->attach($me->id);
        $me->blockedUsers()->attach($blocked->id);
        $me->forgetBlockedUsers();

        $rows = $this->withHeaders($this->bearer($me))
            ->getJson('/api/v1/settings')
            ->assertOk()
            ->json('data.followers');

        $byUser = collect($rows)->keyBy('id');
        $this->assertTrue($byUser[$blocked->id]['gone'], 'a blocked follower is drawn ashen');
        $this->assertFalse($byUser[$friend->id]['gone']);
    }
}
