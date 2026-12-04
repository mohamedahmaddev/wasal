<?php

namespace Tests\Feature;

use App\Models\Group;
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

    public function test_a_public_group_is_readable_and_a_private_one_is_not(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $public = Group::create(['name' => 'Open', 'slug' => 'open', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $public->members()->attach($owner->id, ['role' => 'owner']);

        $private = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $private->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($other)->get('/groups/open')->assertOk();
        $this->actingAs($other)->get('/groups/shut')->assertForbidden();

        $this->actingAs($owner)->get('/groups/shut')->assertOk();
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
}
