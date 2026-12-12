<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A person I blocked should not come back to me through a side door: the group's
 * member faces, the event's guest list, my visitors.
 */
class BlockedPeopleListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_blocked_member_is_not_in_the_group_member_list_in_the_app(): void
    {
        $me = User::factory()->create(['username' => 'blocker_in_group']);
        $blocked = User::factory()->create(['username' => 'blocked_in_group', 'name' => 'شخص محظور']);
        $group = Group::create(['name' => 'جروب', 'slug' => 'blocked-list-group', 'privacy' => 'public', 'owner_id' => $me->id]);
        $group->members()->attach($me->id, ['role' => 'owner']);
        $group->members()->attach($blocked->id, ['role' => 'member']);
        $me->blockedUsers()->attach($blocked->id);

        [, $token] = ApiToken::issue($me);

        $names = collect($this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/groups/'.$group->slug.'/members')
            ->assertOk()
            ->json('members'))->pluck('user.username');

        $this->assertFalse($names->contains('blocked_in_group'));
        $this->assertTrue($names->contains('blocker_in_group'));
    }

    public function test_a_blocked_member_is_not_among_the_faces_on_the_group_page(): void
    {
        $me = User::factory()->create(['username' => 'blocker_on_web']);
        $blocked = User::factory()->create(['username' => 'blocked_on_web', 'name' => 'اسم محظور']);
        $group = Group::create(['name' => 'جروب ويب', 'slug' => 'blocked-web-group', 'privacy' => 'public', 'owner_id' => $me->id]);
        $group->members()->attach($me->id, ['role' => 'owner']);
        $group->members()->attach($blocked->id, ['role' => 'member']);
        $me->blockedUsers()->attach($blocked->id);

        $this->actingAs($me)
            ->get('/groups/'.$group->slug)
            ->assertOk()
            ->assertDontSee('blocked_on_web');
    }

    public function test_a_blocked_guest_is_not_in_the_event_guest_list(): void
    {
        $host = User::factory()->create();
        $me = User::factory()->create();
        $blocked = User::factory()->create(['username' => 'blocked_guest']);
        $event = Event::create([
            'user_id' => $host->id,
            'title' => 'لمة',
            'starts_at' => now()->addDays(3)->startOfHour(),
            'privacy' => 'public',
        ]);
        $event->attendees()->create(['user_id' => $me->id, 'status' => 'going']);
        $event->attendees()->create(['user_id' => $blocked->id, 'status' => 'going']);
        $me->blockedUsers()->attach($blocked->id);

        [, $token] = ApiToken::issue($me);

        $usernames = collect($this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events/'.$event->id)
            ->assertOk()
            ->json('data.people'))->pluck('username');

        $this->assertFalse($usernames->contains('blocked_guest'));
        $this->assertTrue($usernames->contains($me->username));
    }
}
