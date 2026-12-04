<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_can_create_a_group_and_becomes_its_owner(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post('/groups', [
            'name' => 'مبرمجين القاهرة',
            'description' => 'جروب للكود',
            'privacy' => 'public',
        ])->assertRedirect();

        $group = Group::firstOrFail();

        $this->assertSame($me->id, $group->owner_id);
        $this->assertSame('public', $group->privacy);
        $this->assertTrue($group->isMember($me));
        $this->assertSame('owner', $group->members()->whereKey($me->id)->first()->pivot->role);
        $this->assertNotEmpty($group->slug);
    }

    public function test_two_groups_with_the_same_name_get_different_slugs(): void
    {
        $me = User::factory()->create();

        foreach ([1, 2] as $ignored) {
            $this->actingAs($me)->post('/groups', ['name' => 'Test Group', 'privacy' => 'public'])->assertRedirect();
        }

        $this->assertSame(2, Group::count());
        $this->assertSame(2, Group::distinct()->count('slug'));
    }

    public function test_a_private_group_shows_its_name_but_not_its_wall(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $private = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $private->members()->attach($owner->id, ['role' => 'owner']);
        Post::create(['user_id' => $owner->id, 'group_id' => $private->id, 'body' => 'secret words']);

        $this->actingAs($other)->get('/groups/shut')
            ->assertOk()
            ->assertSee('Shut')
            ->assertDontSee('secret words')
            ->assertSee('طلب انضمام');

        $this->actingAs($owner)->get('/groups/shut')->assertOk()->assertSee('secret words');
    }

    public function test_asking_to_join_a_private_group_waits_for_the_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/shut/join')->assertRedirect();

        $this->assertFalse($group->isMember($other));
        $this->assertDatabaseHas('group_join_requests', ['group_id' => $group->id, 'user_id' => $other->id, 'status' => 'pending']);

        // The owner sees the request on the group page.
        $this->actingAs($owner)->get('/groups/shut')->assertSee($other->name);

        // ...and gets one bell notification about it, not two.
        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_asking_twice_does_not_pile_up_notifications(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/shut/join');
        $this->actingAs($other)->post('/groups/shut/join');

        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_the_owner_can_accept_a_request(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/shut/join');
        $request = GroupJoinRequest::firstOrFail();

        $this->actingAs($owner)->post("/groups/shut/requests/{$request->id}/approve")->assertRedirect();

        $this->assertTrue($group->isMember($other));
        $this->assertSame('approved', $request->fresh()->status);

        // The person who asked is told they got in.
        $this->assertSame(1, $other->fresh()->notifications()->count());
    }

    public function test_the_owner_can_refuse_a_request(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/shut/join');
        $request = GroupJoinRequest::firstOrFail();

        $this->actingAs($owner)->delete("/groups/shut/requests/{$request->id}")->assertRedirect();

        $this->assertFalse($group->isMember($other));
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_an_admin_can_answer_requests(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);
        $group->members()->attach($admin->id, ['role' => 'admin']);

        $this->actingAs($other)->post('/groups/shut/join');
        $request = GroupJoinRequest::firstOrFail();

        $this->actingAs($admin)->post("/groups/shut/requests/{$request->id}/approve")->assertRedirect();
        $this->assertTrue($group->fresh()->isMember($other));
    }

    public function test_a_request_can_be_taken_back(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/shut/join');
        $this->assertDatabaseCount('group_join_requests', 1);

        $this->actingAs($other)->delete('/groups/shut/request')->assertRedirect();

        $this->assertDatabaseCount('group_join_requests', 0);
        $this->assertFalse($group->isMember($other));
    }

    public function test_joining_and_leaving_changes_the_membership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $group = Group::create(['name' => 'Joinable', 'slug' => 'joinable', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/joinable/join')->assertRedirect();
        $this->assertTrue($group->isMember($other));

        $this->actingAs($other)->post('/groups/joinable/leave')->assertRedirect();
        $this->assertFalse($group->isMember($other));
    }

    public function test_the_owner_cannot_leave_their_own_group(): void
    {
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'Mine', 'slug' => 'mine', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($owner)->post('/groups/mine/leave')->assertSessionHasErrors('group');
        $this->assertTrue($group->isMember($owner));
    }

    public function test_only_members_can_post_in_a_group(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $group = Group::create(['name' => 'Wall', 'slug' => 'wall', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->post('/groups/wall/posts', ['body' => 'hello'])->assertForbidden();

        $this->actingAs($owner)->post('/groups/wall/posts', ['body' => 'hello'])->assertRedirect();

        $post = Post::firstOrFail();
        $this->assertSame($group->id, $post->group_id);
        $this->assertSame('hello', $post->body);
    }

    public function test_a_member_can_invite_someone_by_username(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $invitee = User::factory()->create(['username' => 'invited_one']);
        $group = Group::create(['name' => 'Crew', 'slug' => 'crew', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $this->actingAs($member)->post('/groups/crew/invite', ['username' => '@invited_one'])->assertRedirect();

        $this->assertTrue($group->fresh()->isMember($invitee));
        $this->assertSame(1, $invitee->fresh()->notifications()->count());
    }

    public function test_an_unknown_username_is_an_error_not_a_crash(): void
    {
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'Crew', 'slug' => 'crew', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($owner)->post('/groups/crew/invite', ['username' => 'nobody_here'])
            ->assertSessionHasErrors('username');
    }

    public function test_someone_outside_the_group_cannot_invite(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $invitee = User::factory()->create(['username' => 'invited_two']);
        $group = Group::create(['name' => 'Crew', 'slug' => 'crew', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($outsider)->post('/groups/crew/invite', ['username' => 'invited_two'])->assertForbidden();

        $this->assertFalse($group->fresh()->isMember($invitee));
    }

    public function test_inviting_someone_who_already_asked_clears_the_request(): void
    {
        $owner = User::factory()->create();
        $asker = User::factory()->create(['username' => 'asker_one']);
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($asker)->post('/groups/shut/join');
        $this->assertDatabaseHas('group_join_requests', ['group_id' => $group->id, 'user_id' => $asker->id, 'status' => 'pending']);

        $this->actingAs($owner)->post('/groups/shut/invite', ['username' => 'asker_one']);

        $this->assertTrue($group->fresh()->isMember($asker));
        $this->assertDatabaseMissing('group_join_requests', ['group_id' => $group->id, 'user_id' => $asker->id, 'status' => 'pending']);
    }
}
