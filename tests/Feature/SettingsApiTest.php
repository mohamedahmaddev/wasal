<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_settings_lists_privacy_blocked_accounts_and_followers_with_their_lists(): void
    {
        $me = User::factory()->create(['story_privacy' => 'followers', 'message_privacy' => 'followers']);
        $follower = User::factory()->create(['name' => 'Ahmed']);
        $blocked = User::factory()->create(['name' => 'Zaki']);

        $me->followers()->attach($follower->id);
        $me->closeFriends()->attach($follower->id);
        $me->blockedUsers()->attach($blocked->id);

        $data = $this->withHeaders($this->bearer($me))->getJson('/api/v1/settings')->assertOk()->json('data');

        $this->assertSame('followers', $data['story_privacy']);
        $this->assertSame('followers', $data['message_privacy']);
        $this->assertSame([$blocked->username], array_column($data['blocked'], 'username'));
        $this->assertSame([$follower->username], array_column($data['followers'], 'username'));
        $this->assertTrue($data['followers'][0]['close']);
        $this->assertFalse($data['followers'][0]['hidden']);
    }

    public function test_privacy_levels_can_be_changed(): void
    {
        $me = User::factory()->create();

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/settings', [
            'story_privacy' => 'followers',
            'message_privacy' => 'off',
        ])->assertOk()->assertJsonPath('data.story_privacy', 'followers');

        $me->refresh();
        $this->assertSame('followers', $me->story_privacy);
        $this->assertSame('off', $me->message_privacy);

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/settings', ['story_privacy' => 'nobody'])
            ->assertStatus(422);
    }

    public function test_close_friend_and_hidden_toggles_flip_both_ways(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $headers = $this->bearer($me);

        $this->withHeaders($headers)->postJson("/api/v1/settings/close/{$other->username}")->assertOk()->assertJsonPath('on', true);
        $this->assertTrue($me->closeFriends()->where('friend_id', $other->id)->exists());

        $this->withHeaders($headers)->postJson("/api/v1/settings/close/{$other->username}")->assertOk()->assertJsonPath('on', false);
        $this->assertFalse($me->closeFriends()->where('friend_id', $other->id)->exists());

        $this->withHeaders($headers)->postJson("/api/v1/settings/hidden/{$other->username}")->assertOk()->assertJsonPath('on', true);
        $this->assertTrue($me->storyHidden()->where('hidden_id', $other->id)->exists());
    }

    public function test_blocking_drops_the_follow_in_both_directions_and_unblocking_restores_access(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $me->following()->attach($other->id);
        $other->following()->attach($me->id);

        $headers = $this->bearer($me);

        $this->withHeaders($headers)->postJson("/api/v1/users/{$other->username}/block")
            ->assertOk()->assertJsonPath('blocked', true);

        $this->assertTrue($me->hasBlocked($other));
        $this->assertFalse($me->following()->where('followed_id', $other->id)->exists());
        $this->assertFalse($other->following()->where('followed_id', $me->id)->exists());

        $this->withHeaders($headers)->postJson("/api/v1/users/{$other->username}/block")
            ->assertOk()->assertJsonPath('blocked', false);
        $this->assertFalse($me->hasBlocked($other));

        $this->withHeaders($headers)->postJson("/api/v1/users/{$me->username}/block")->assertStatus(422);
    }
}
