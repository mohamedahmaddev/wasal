<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupManageTest extends TestCase
{
    use RefreshDatabase;

    private function group(User $owner, string $slug = 'crew'): Group
    {
        $group = Group::create(['name' => 'Crew', 'slug' => $slug, 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        return $group;
    }

    public function test_the_owner_can_change_the_group(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $this->actingAs($owner)->put('/groups/crew', [
            'name' => 'Crew Two',
            'description' => 'new words',
            'privacy' => 'private',
        ])->assertRedirect('/groups/crew');

        $group->refresh();
        $this->assertSame('Crew Two', $group->name);
        $this->assertSame('private', $group->privacy);
    }

    public function test_a_member_who_is_not_the_owner_cannot_change_the_group(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($other->id, ['role' => 'admin']);

        $this->actingAs($other)->put('/groups/crew', ['name' => 'Hijacked', 'privacy' => 'public'])->assertForbidden();

        $this->assertSame('Crew', $group->fresh()->name);
    }

    public function test_deleting_a_group_takes_its_posts_with_it(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);

        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'inside']);

        $this->actingAs($owner)->delete('/groups/crew')->assertRedirect('/groups');

        $this->assertSame(0, Group::count());
        $this->assertSame(0, Post::count());
        $this->assertDatabaseCount('group_members', 0);
    }

    public function test_the_owner_can_promote_and_demote_a_member(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($other->id, ['role' => 'member']);

        $this->actingAs($owner)->post("/groups/crew/members/{$other->id}/role", ['role' => 'admin'])->assertRedirect();
        $this->assertSame('admin', $group->members()->whereKey($other->id)->first()->pivot->role);

        $this->actingAs($owner)->post("/groups/crew/members/{$other->id}/role", ['role' => 'member'])->assertRedirect();
        $this->assertSame('member', $group->members()->whereKey($other->id)->first()->pivot->role);
    }

    public function test_the_owner_role_cannot_be_changed_or_removed(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $this->actingAs($owner)->post("/groups/crew/members/{$owner->id}/role", ['role' => 'member'])->assertForbidden();
        $this->actingAs($owner)->delete("/groups/crew/members/{$owner->id}")->assertForbidden();

        $this->assertSame('owner', $group->members()->whereKey($owner->id)->first()->pivot->role);
    }

    public function test_an_admin_removes_plain_members_but_not_other_admins(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($otherAdmin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        // An admin cannot touch another admin or the owner.
        $this->actingAs($admin)->delete("/groups/crew/members/{$otherAdmin->id}")->assertForbidden();
        $this->actingAs($admin)->delete("/groups/crew/members/{$owner->id}")->assertForbidden();

        // A plain member is fair game.
        $this->actingAs($admin)->delete("/groups/crew/members/{$member->id}")->assertRedirect();
        $this->assertFalse($group->isMember($member));
    }

    public function test_the_members_page_is_for_members_only(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->group($owner);

        $this->actingAs($owner)->get('/groups/crew/members')->assertOk();
        $this->actingAs($stranger)->get('/groups/crew/members')->assertForbidden();
    }

    public function test_members_can_be_searched_and_filtered_by_role(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['name' => 'أحمد الأدمن', 'username' => 'admin_one']);
        $member = User::factory()->create(['name' => 'منى العضو', 'username' => 'mona_member']);
        $group = $this->group($owner);
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        // The header shows the filtered total, so one match means the filter worked.
        $this->actingAs($owner)->get('/groups/crew/members?q='.urlencode('منى'))
            ->assertOk()->assertSee('منى العضو')->assertSee('<span class="text-xs muted">1</span>', false);

        $this->actingAs($owner)->get('/groups/crew/members?role=admin')
            ->assertOk()->assertSee('أحمد الأدمن')->assertSee('<span class="text-xs muted">1</span>', false);

        // Nothing matches: the page says so instead of showing everyone.
        $this->actingAs($owner)->get('/groups/crew/members?q=nobody_matches_this')
            ->assertOk()->assertSee(__('مفيش أعضاء بالفلتر ده.'));
    }

    public function test_only_the_owner_hands_out_the_admin_badge(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $this->actingAs($admin)->post("/groups/crew/members/{$member->id}/role", ['role' => 'admin'])->assertForbidden();
        $this->assertSame('member', $group->members()->whereKey($member->id)->first()->pivot->role);

        $this->actingAs($owner)->post("/groups/crew/members/{$member->id}/role", ['role' => 'admin'])->assertRedirect();
        $this->assertSame('admin', $group->members()->whereKey($member->id)->first()->pivot->role);
    }

    public function test_an_admin_sees_pending_requests_on_the_group_page(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $asker = User::factory()->create();
        $group = Group::create(['name' => 'Shut', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);
        $group->members()->attach($admin->id, ['role' => 'admin']);

        $this->actingAs($asker)->post('/groups/shut/join');

        $this->actingAs($admin)->get('/groups/shut')->assertOk()->assertSee('طلبات انضمام');
    }
}
