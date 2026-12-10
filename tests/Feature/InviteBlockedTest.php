<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Nobody can be pulled into a group by someone they blocked, or who blocked them. */
class InviteBlockedTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_group_invite_refuses_a_blocked_pair_either_way(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create(['username' => 'invite_other']);
        $group = Group::create(['name' => 'G', 'slug' => 'g-inv', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $other->blockedUsers()->attach($owner->id);
        $this->withHeaders($this->headers($owner))->postJson('/api/v1/groups/g-inv/invite', ['username' => 'invite_other'])->assertStatus(404);
        $this->assertFalse($group->fresh()->isMember($other));

        $other->blockedUsers()->detach($owner->id);
        $owner->blockedUsers()->attach($other->id);
        $this->withHeaders($this->headers($owner))->postJson('/api/v1/groups/g-inv/invite', ['username' => 'invite_other'])->assertStatus(404);
        $this->assertFalse($group->fresh()->isMember($other));
    }
}
