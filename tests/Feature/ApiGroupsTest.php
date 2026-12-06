<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Groups in the app: the same rules the website enforces, served as JSON. */
class ApiGroupsTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function group(User $owner, string $slug = 'shut', string $privacy = 'public', string $name = 'جروب'): Group
    {
        $group = Group::create(['name' => $name, 'slug' => $slug, 'privacy' => $privacy, 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        return $group;
    }

    public function test_index_lists_my_groups_and_public_groups_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $mine = $this->group($other, 'mine', 'public', 'جروب أنا فيه');
        $mine->members()->attach($me->id, ['role' => 'member']);
        $this->group($other, 'open', 'public', 'جروب مفتوح');
        $this->group($other, 'shut', 'private', 'جروب مقفول');

        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/groups')->assertOk();

        $slugs = collect($res->json('groups'))->pluck('slug');
        $this->assertTrue($slugs->contains('open'));
        $this->assertFalse($slugs->contains('shut'), 'a private group is not advertised');
        $this->assertSame(['mine'], collect($res->json('mine'))->pluck('slug')->all());
        $this->assertTrue($res->json('mine.0.is_member'));
        $this->assertSame('member', $res->json('mine.0.my_role'));
    }

    public function test_search_narrows_the_open_groups(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $this->group($owner, 'books', 'public', 'نادي الكتاب');
        $this->group($owner, 'cars', 'public', 'عشاق العربيات');

        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/groups?q=الكتاب')->assertOk();

        $this->assertSame(['books'], collect($res->json('groups'))->pluck('slug')->all());
    }

    public function test_a_public_group_shows_its_wall_to_anyone(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = $this->group($owner);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام الجروب']);

        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/groups/shut')->assertOk();

        $this->assertTrue($res->json('can_see'));
        $this->assertSame('كلام الجروب', $res->json('posts.0.body'));
        $this->assertFalse($res->json('group.is_member'));
        $this->assertSame('shut', $res->json('group.slug'));
    }

    public function test_a_private_group_hides_its_wall_until_you_are_in(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = $this->group($owner, 'shut', 'private');
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'سري']);

        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/groups/shut')->assertOk();
        $this->assertFalse($res->json('can_see'));
        $this->assertSame([], $res->json('posts'));
        $this->assertSame('جروب', $res->json('group.name'));

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/join')->assertOk();
        $this->assertFalse($group->fresh()->isMember($me), 'a private group still asks first');

        $group->members()->attach($me->id, ['role' => 'member']);
        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/groups/shut')->assertOk();
        $this->assertTrue($res->json('can_see'));
        $this->assertSame('سري', $res->json('posts.0.body'));
    }

    public function test_joining_a_public_group_adds_you_and_notifies_nobody(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $res = $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/join')->assertOk();

        $this->assertTrue($group->fresh()->isMember($me));
        $this->assertTrue($res->json('group.is_member'));
        $this->assertSame(0, $owner->fresh()->notifications()->count());
    }

    public function test_joining_a_private_group_tells_the_owner_once(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $this->group($owner, 'shut', 'private');

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/join')->assertOk();
        $res = $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/join')->assertOk();

        $this->assertTrue($res->json('group.requested'));
        $this->assertDatabaseHas('group_join_requests', ['user_id' => $me->id, 'status' => 'pending']);
        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_leaving_works_but_the_owner_cannot_leave(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($me->id, ['role' => 'member']);

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/leave')->assertOk();
        $this->assertFalse($group->fresh()->isMember($me));

        $this->withHeaders($this->bearer($owner))->postJson('/api/v1/groups/shut/leave')->assertStatus(422);
        $this->assertTrue($group->fresh()->isMember($owner));
    }

    public function test_only_members_can_post_on_the_wall(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/posts', ['body' => 'أول بوست'])
            ->assertStatus(403);

        $group->members()->attach($me->id, ['role' => 'member']);
        $res = $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups/shut/posts', ['body' => 'أول بوست'])
            ->assertStatus(201);

        $this->assertSame('أول بوست', $res->json('post.body'));
        $this->assertDatabaseHas('posts', ['group_id' => $group->id, 'user_id' => $me->id, 'body' => 'أول بوست']);
    }

    public function test_a_person_can_start_a_group_from_the_app(): void
    {
        $me = User::factory()->create();

        $res = $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups', [
            'name' => 'نادي القراية',
            'description' => 'كل واحد يقرا ويحكي',
            'privacy' => 'private',
        ])->assertStatus(201);

        $group = Group::firstOrFail();
        $this->assertSame($me->id, $group->owner_id);
        $this->assertSame('private', $group->privacy);
        $this->assertTrue($group->isMember($me));
        $this->assertSame('owner', $group->members()->whereKey($me->id)->first()->pivot->role);
        $this->assertNotEmpty($group->slug);
        $this->assertTrue($res->json('group.is_member'));
        $this->assertSame('owner', $res->json('group.my_role'));
    }

    public function test_two_groups_with_the_same_name_get_different_slugs(): void
    {
        $me = User::factory()->create();

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups', ['name' => 'Readers', 'privacy' => 'public'])->assertStatus(201);
        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups', ['name' => 'Readers', 'privacy' => 'public'])->assertStatus(201);

        $this->assertSame(2, Group::count());
        $this->assertSame(2, Group::distinct()->count('slug'));
    }

    public function test_a_group_needs_a_name_and_a_privacy(): void
    {
        $me = User::factory()->create();

        $this->withHeaders($this->bearer($me))->postJson('/api/v1/groups', ['name' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'privacy']);
    }

    public function test_the_owner_sees_pending_requests_and_can_let_someone_in(): void
    {
        $owner = User::factory()->create();
        $asker = User::factory()->create();
        $group = $this->group($owner, 'shut', 'private');

        $this->withHeaders($this->bearer($asker))->postJson('/api/v1/groups/shut/join')->assertOk();
        $requestId = $group->joinRequests()->firstOrFail()->id;

        // Only the people who run the group see the queue.
        $this->withHeaders($this->bearer($asker))->getJson('/api/v1/groups/shut/requests')->assertStatus(403);

        $res = $this->withHeaders($this->bearer($owner))->getJson('/api/v1/groups/shut/requests')->assertOk();
        $this->assertSame($asker->username, $res->json('requests.0.user.username'));

        $this->withHeaders($this->bearer($owner))->postJson("/api/v1/groups/shut/requests/$requestId/approve")->assertOk();

        $this->assertTrue($group->fresh()->isMember($asker));
        $this->assertSame('approved', $group->joinRequests()->firstOrFail()->status);
        $this->assertSame(1, $asker->fresh()->notifications()->count());
        $this->assertSame([], $this->withHeaders($this->bearer($owner))->getJson('/api/v1/groups/shut/requests')->json('requests'));
    }

    public function test_the_owner_can_say_no_and_the_request_stops_showing(): void
    {
        $owner = User::factory()->create();
        $asker = User::factory()->create();
        $group = $this->group($owner, 'shut', 'private');
        $this->withHeaders($this->bearer($asker))->postJson('/api/v1/groups/shut/join')->assertOk();
        $requestId = $group->joinRequests()->firstOrFail()->id;

        $this->withHeaders($this->bearer($owner))->postJson("/api/v1/groups/shut/requests/$requestId/reject")->assertOk();

        $this->assertFalse($group->fresh()->isMember($asker));
        $this->assertSame('rejected', $group->joinRequests()->firstOrFail()->status);
        $this->assertSame(0, $asker->fresh()->notifications()->count());
    }

    public function test_a_stranger_cannot_answer_someone_elses_requests(): void
    {
        $owner = User::factory()->create();
        $asker = User::factory()->create();
        $stranger = User::factory()->create();
        $group = $this->group($owner, 'shut', 'private');
        $this->withHeaders($this->bearer($asker))->postJson('/api/v1/groups/shut/join')->assertOk();
        $requestId = $group->joinRequests()->firstOrFail()->id;

        $this->withHeaders($this->bearer($stranger))->postJson("/api/v1/groups/shut/requests/$requestId/approve")->assertStatus(403);
        $this->assertFalse($group->fresh()->isMember($asker));
    }

    public function test_the_group_api_needs_a_token(): void
    {
        $this->getJson('/api/v1/groups')->assertStatus(401);
    }

    public function test_the_owner_edits_the_group_and_the_slug_stays(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, 'shut', 'public', 'جروب الكتاب');

        $this->withHeaders($this->bearer($owner))
            ->putJson('/api/v1/groups/shut', [
                'name' => 'جروب الكتاب الجديد',
                'description' => 'بنقرا كل أسبوع',
                'privacy' => 'private',
            ])
            ->assertOk()
            ->assertJsonPath('group.name', 'جروب الكتاب الجديد')
            ->assertJsonPath('group.slug', 'shut')
            ->assertJsonPath('group.privacy', 'private');

        $this->assertDatabaseHas('groups', ['id' => $group->id, 'slug' => 'shut', 'name' => 'جروب الكتاب الجديد', 'privacy' => 'private']);
    }

    public function test_a_member_who_is_not_the_owner_cannot_edit_or_delete(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner, 'shut', 'public', 'جروب');
        $group->members()->attach($member->id, ['role' => 'admin']);

        $h = $this->bearer($member);
        $this->withHeaders($h)->putJson('/api/v1/groups/shut', ['name' => 'اسم جديد', 'privacy' => 'public'])->assertForbidden();
        $this->withHeaders($h)->deleteJson('/api/v1/groups/shut')->assertForbidden();
        $this->assertDatabaseHas('groups', ['id' => $group->id, 'name' => 'جروب']);
    }

    public function test_deleting_a_group_takes_its_posts_and_members(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner, 'shut', 'public', 'جروب');
        $group->members()->attach($member->id, ['role' => 'member']);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'بوست جوه الجروب']);

        $this->withHeaders($this->bearer($owner))->deleteJson('/api/v1/groups/shut')
            ->assertOk()->assertJsonPath('deleted', true);

        $this->assertDatabaseMissing('groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('posts', ['group_id' => $group->id]);
        $this->assertDatabaseMissing('group_members', ['group_id' => $group->id]);
    }

    public function test_members_are_listed_with_their_roles_for_members_only(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $group = $this->group($owner, 'shut', 'public', 'جروب');
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $res = $this->withHeaders($this->bearer($member))->getJson('/api/v1/groups/shut/members')->assertOk();
        $roles = collect($res->json('members'))->pluck('role', 'user.username');

        $this->assertSame('owner', $roles[$owner->username]);
        $this->assertSame('admin', $roles[$admin->username]);
        $this->assertSame('member', $roles[$member->username]);
        $this->assertFalse($res->json('can_manage'));
        $this->assertFalse($res->json('is_owner'));

        $this->withHeaders($this->bearer($stranger))->getJson('/api/v1/groups/shut/members')->assertForbidden();
    }

    public function test_inviting_adds_the_person_and_tells_them_once(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create(['name' => 'Invited Person']);
        $group = $this->group($owner, 'shut', 'public', 'جروب');
        $h = $this->bearer($owner);

        $this->withHeaders($h)->postJson('/api/v1/groups/shut/invite', ['username' => '@'.$invitee->username])
            ->assertCreated()->assertJsonPath('members', 2);

        $this->assertTrue($group->fresh()->isMember($invitee));
        $this->assertSame(1, $invitee->unreadNotifications()->count());

        // Inviting again says they are in already, and never doubles the membership.
        $this->withHeaders($h)->postJson('/api/v1/groups/shut/invite', ['username' => $invitee->username])
            ->assertStatus(409);
        $this->assertSame(2, $group->fresh()->members()->count());
    }

    public function test_inviting_an_unknown_username_is_a_404(): void
    {
        $owner = User::factory()->create();
        $this->group($owner, 'shut');

        $this->withHeaders($this->bearer($owner))->postJson('/api/v1/groups/shut/invite', ['username' => 'no_such_person'])
            ->assertNotFound();
    }

    public function test_the_owner_promotes_and_demotes_but_an_admin_cannot(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner, 'shut');
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $this->withHeaders($this->bearer($owner))
            ->postJson('/api/v1/groups/shut/members/'.$member->username.'/role', ['role' => 'admin'])
            ->assertOk()->assertJsonPath('role', 'admin');
        $this->assertSame('admin', $group->fresh()->roleOf($member));

        // An admin can hand their own badge back...
        $this->withHeaders($this->bearer($admin))
            ->postJson('/api/v1/groups/shut/members/'.$admin->username.'/role', ['role' => 'member'])
            ->assertOk();
        $this->assertSame('member', $group->fresh()->roleOf($admin));

        // ...but cannot promote anybody.
        $this->withHeaders($this->bearer($admin))
            ->postJson('/api/v1/groups/shut/members/'.$owner->username.'/role', ['role' => 'member'])
            ->assertForbidden();
    }

    public function test_removing_members_follows_the_website_rules(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner, 'shut');
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        // The owner removes a plain member.
        $this->withHeaders($this->bearer($owner))
            ->deleteJson('/api/v1/groups/shut/members/'.$member->username)
            ->assertOk()->assertJsonPath('removed', true);
        $this->assertFalse($group->fresh()->isMember($member));

        // Nobody removes the owner, and nobody removes themselves.
        $this->withHeaders($this->bearer($admin))
            ->deleteJson('/api/v1/groups/shut/members/'.$owner->username)->assertForbidden();
        $this->withHeaders($this->bearer($owner))
            ->deleteJson('/api/v1/groups/shut/members/'.$owner->username)->assertForbidden();
        $this->assertTrue($group->fresh()->isMember($owner));
    }

    public function test_the_owner_uploads_a_cover_and_outsiders_cannot(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner, 'shut');
        $group->members()->attach($member->id, ['role' => 'member']);

        $this->withHeaders($this->bearer($owner))
            ->post('/api/v1/groups/shut/cover', ['image' => \Illuminate\Http\UploadedFile::fake()->image('cover.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('group.slug', 'shut');

        $this->assertNotNull($group->fresh()->cover);

        $this->withHeaders($this->bearer($member))
            ->post('/api/v1/groups/shut/cover', ['image' => \Illuminate\Http\UploadedFile::fake()->image('cover.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertForbidden();
    }
}
