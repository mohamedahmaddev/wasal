<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A group or a page can be opened to anyone, and the admin decides whether the
 * people who run them may make that choice themselves.
 */
class GuestVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SiteSettings::flush();
    }

    private function group(User $owner, array $extra = []): Group
    {
        $group = Group::create(array_merge(['name' => 'جروب تجربة', 'slug' => 'test-group', 'privacy' => 'public', 'owner_id' => $owner->id], $extra));
        $group->members()->attach($owner->id, ['role' => 'owner']);

        return $group;
    }

    private function page(User $owner, array $extra = []): Page
    {
        return Page::create(array_merge(['name' => 'صفحة تجربة', 'slug' => 'test-page', 'category' => 'business', 'owner_id' => $owner->id], $extra));
    }

    public function test_a_closed_group_sends_a_guest_to_the_sign_in_page(): void
    {
        $group = $this->group(User::factory()->create());

        $this->get('/groups/'.$group->slug)->assertRedirect('/login');
    }

    public function test_an_open_group_shows_its_wall_to_a_guest(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, ['guest_view' => true]);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام في الجروب']);

        $this->get('/groups/'.$group->slug)
            ->assertOk()
            ->assertSee('كلام في الجروب')
            ->assertSee('سجّل دخول عشان تنضم')
            ->assertSee('data-share-url', false)
            ->assertSee('og:image', false);
    }

    public function test_a_closed_page_sends_a_guest_to_the_sign_in_page_and_an_open_one_does_not(): void
    {
        $owner = User::factory()->create();
        $closed = $this->page($owner);
        $open = $this->page($owner, ['guest_view' => true, 'slug' => 'open-page']);

        $this->get('/pages/'.$closed->slug)->assertRedirect('/login');
        $this->get('/pages/'.$open->slug)->assertOk()->assertSee('صفحة تجربة');
    }

    public function test_the_owner_may_open_it_while_the_admin_allows_it(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $this->actingAs($owner)->put('/groups/'.$group->slug, [
            'name' => 'جروب تجربة',
            'privacy' => 'public',
            'guest_view' => '1',
        ])->assertRedirect();

        $this->assertTrue($group->fresh()->isOpenToGuests());
    }

    public function test_a_member_who_does_not_run_the_group_may_not_change_it(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($member->id, ['role' => 'member']);

        $this->actingAs($member)->put('/groups/'.$group->slug, [
            'name' => 'اسم جديد',
            'privacy' => 'public',
            'guest_view' => '1',
        ])->assertForbidden();

        $this->assertFalse($group->fresh()->isOpenToGuests());
    }

    public function test_an_admin_of_the_group_can_edit_it_like_the_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($admin->id, ['role' => 'admin']);

        $this->actingAs($admin)->get('/groups/'.$group->slug.'/edit')->assertOk();
        $this->actingAs($admin)->put('/groups/'.$group->slug, [
            'name' => 'جروب بعد التعديل',
            'privacy' => 'public',
            'guest_view' => '1',
        ])->assertRedirect();

        $this->assertSame('جروب بعد التعديل', $group->fresh()->name);
        $this->assertTrue($group->fresh()->isOpenToGuests());
    }

    public function test_when_the_admin_turns_the_choice_off_only_he_can_open_one(): void
    {
        SiteSettings::put(SiteSettings::MEMBERS_CAN_OPEN_GROUPS, false);
        SiteSettings::flush();

        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        $group = $this->group($owner);

        // The owner's form no longer offers it, and the value is ignored.
        $this->actingAs($owner)->get('/groups/'.$group->slug.'/edit')->assertOk()->assertDontSee('name="guest_view"', false);
        $this->actingAs($owner)->put('/groups/'.$group->slug, [
            'name' => 'جروب تجربة',
            'privacy' => 'public',
            'guest_view' => '1',
        ])->assertRedirect();
        $this->assertFalse($group->fresh()->isOpenToGuests());

        // The admin can still do it himself.
        $this->actingAs($admin)->put('/groups/'.$group->slug, [
            'name' => 'جروب تجربة',
            'privacy' => 'public',
            'guest_view' => '1',
        ])->assertRedirect();
        $this->assertTrue($group->fresh()->isOpenToGuests());
    }

    public function test_the_admin_dashboard_switch_saves(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('members_can_open_groups', false);
        $this->actingAs($admin)->post('/admin/settings', ['members_can_open_groups' => '1'])->assertRedirect();
        SiteSettings::flush();
        $this->assertTrue(SiteSettings::membersCanOpenGroups());

        $this->actingAs($admin)->post('/admin/settings', [])->assertRedirect();
        SiteSettings::flush();
        $this->assertFalse(SiteSettings::membersCanOpenGroups());
    }

    public function test_the_api_tells_the_phone_who_decides(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);
        [, $token] = \App\Models\ApiToken::issue($owner);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/groups/'.$group->slug)
            ->assertOk()
            ->assertJsonPath('group.can_set_visibility', true)
            ->assertJsonPath('group.guest_view', false);
    }

    public function test_a_post_in_a_closed_group_does_not_open_through_its_own_link(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);
        $post = Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام للأعضاء']);

        $this->get('/posts/'.$post->id)->assertForbidden();

        $group->forceFill(['guest_view' => true])->save();
        $this->get('/posts/'.$post->id)->assertOk()->assertSee('كلام للأعضاء');
    }

    public function test_a_member_still_reads_the_post_of_a_closed_group(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->group($owner);
        $group->members()->attach($member->id, ['role' => 'member']);
        $post = Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام للأعضاء']);

        $this->actingAs($member)->get('/posts/'.$post->id)->assertOk();
    }

    public function test_a_post_on_a_closed_page_does_not_open_through_its_own_link(): void
    {
        $owner = User::factory()->create();
        $closed = $this->page($owner);
        $closedPost = Post::create(['user_id' => $owner->id, 'page_id' => $closed->id, 'body' => 'كلام على صفحة مقفولة']);

        $this->get('/posts/'.$closedPost->id)->assertForbidden();

        $open = $this->page($owner, ['guest_view' => true, 'slug' => 'open-page-two']);
        $openPost = Post::create(['user_id' => $owner->id, 'page_id' => $open->id, 'body' => 'كلام على صفحة مفتوحة']);
        $this->get('/posts/'.$openPost->id)->assertOk();
    }

    public function test_a_closed_group_stays_closed_even_with_the_guest_switch_on(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, ['privacy' => 'private', 'guest_view' => true]);
        $post = Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'للأعضاء بس']);

        // "مقفول" wins: closed means members, whatever the other switch says.
        $this->get('/groups/'.$group->slug)->assertRedirect('/login');
        $this->get('/posts/'.$post->id)->assertForbidden();
    }

    public function test_the_app_cannot_read_the_comments_of_a_closed_group_post(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, ['privacy' => 'private']);
        $post = Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام للأعضاء']);
        $post->comments()->create(['user_id' => $owner->id, 'body' => 'تعليق جوه الجروب']);

        $outsider = User::factory()->create();
        [, $outsiderToken] = \App\Models\ApiToken::issue($outsider);

        $this->withHeader('Authorization', 'Bearer '.$outsiderToken)
            ->getJson('/api/v1/posts/'.$post->id.'/comments')
            ->assertForbidden()
            ->assertDontSee('تعليق جوه الجروب');

        [, $ownerToken] = \App\Models\ApiToken::issue($owner);

        $bodies = collect($this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->getJson('/api/v1/posts/'.$post->id.'/comments')
            ->assertOk()
            ->json('data'))->pluck('body');

        $this->assertTrue($bodies->contains('تعليق جوه الجروب'));
    }

    public function test_the_app_search_leaves_out_what_is_written_in_a_closed_group(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, ['privacy' => 'private']);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'zqxgroup خبر جوه الجروب']);

        $searcher = User::factory()->create();
        [, $token] = \App\Models\ApiToken::issue($searcher);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/search?q=zqxgroup')
            ->assertOk()
            ->assertDontSee('خبر جوه الجروب');
    }

    public function test_a_hashtag_in_the_app_does_not_carry_a_closed_group_post(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, ['privacy' => 'private']);
        $closed = Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => '#zqxtag كلام جوه الجروب']);
        $open = Post::create(['user_id' => $owner->id, 'body' => '#zqxtag كلام بره الجروب']);

        $tag = \App\Models\Hashtag::firstOrCreate(['name' => 'zqxtag']);
        $closed->hashtags()->attach($tag->id);
        $open->hashtags()->attach($tag->id);

        $reader = User::factory()->create();
        [, $token] = \App\Models\ApiToken::issue($reader);

        $bodies = collect($this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/hashtags/zqxtag')
            ->assertOk()
            ->json('data'))->pluck('body');

        $this->assertTrue($bodies->contains('#zqxtag كلام بره الجروب'));
        $this->assertFalse($bodies->contains('#zqxtag كلام جوه الجروب'));
    }

    public function test_the_app_cannot_read_the_edit_history_of_a_closed_group_post(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner, ['privacy' => 'private']);
        $post = Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'الكلام الجديد']);
        $post->revisions()->create(['body' => 'الكلام القديم']);

        $outsider = User::factory()->create();
        [, $outsiderToken] = \App\Models\ApiToken::issue($outsider);

        $this->withHeader('Authorization', 'Bearer '.$outsiderToken)
            ->getJson('/api/v1/posts/'.$post->id.'/revisions')
            ->assertForbidden();

        [, $ownerToken] = \App\Models\ApiToken::issue($owner);

        $bodies = collect($this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->getJson('/api/v1/posts/'.$post->id.'/revisions')
            ->assertOk()
            ->json('data'))->pluck('body');

        $this->assertTrue($bodies->contains('الكلام القديم'));
    }

    public function test_a_profile_in_the_app_leaves_out_group_and_page_posts(): void
    {
        $owner = User::factory()->create(['username' => 'profile_owner_group']);
        $group = $this->group($owner, ['privacy' => 'private']);
        $page = $this->page($owner, ['slug' => 'profile-owner-page']);

        Post::create(['user_id' => $owner->id, 'body' => 'بوست على البروفايل']);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام جوه الجروب']);
        Post::create(['user_id' => $owner->id, 'page_id' => $page->id, 'body' => 'كلام على الصفحة']);

        $reader = User::factory()->create();
        [, $token] = \App\Models\ApiToken::issue($reader);

        $bodies = collect($this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/users/'.$owner->username.'/posts')
            ->assertOk()
            ->json('data'))->pluck('body');

        $this->assertTrue($bodies->contains('بوست على البروفايل'));
        $this->assertFalse($bodies->contains('كلام جوه الجروب'));
        $this->assertFalse($bodies->contains('كلام على الصفحة'));
    }
}
