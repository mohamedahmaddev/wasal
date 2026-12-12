<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Comment;
use App\Models\Group;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A group's owner and admins run the group: they can remove a member, and now
 * they can take down a post that breaks the rules, from the website or the app.
 */
class GroupModerationTest extends TestCase
{
    use RefreshDatabase;

    private function group(User $owner): Group
    {
        $group = Group::create(['name' => 'جروب', 'slug' => 'moderation-group', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        return $group;
    }

    public function test_a_group_admin_deletes_a_members_post_from_the_app(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group->members()->attach($admin->id, ['role' => 'admin']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $post = Post::create(['user_id' => $member->id, 'group_id' => $group->id, 'body' => 'كلام مرفوض']);

        [, $adminToken] = ApiToken::issue($admin);

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->deleteJson('/api/v1/posts/'.$post->id)
            ->assertOk();

        $this->assertNull(Post::find($post->id));
    }

    public function test_the_app_is_told_who_may_delete(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);
        $member = User::factory()->create();
        $group->members()->attach($member->id, ['role' => 'member']);
        Post::create(['user_id' => $member->id, 'group_id' => $group->id, 'body' => 'كلام']);

        [, $ownerToken] = ApiToken::issue($owner);
        $ownerView = $this->withHeader('Authorization', 'Bearer '.$ownerToken)
            ->getJson('/api/v1/groups/'.$group->slug)
            ->assertOk()
            ->json('posts.0.can_delete');

        [, $memberToken] = ApiToken::issue($member);
        $memberView = $this->withHeader('Authorization', 'Bearer '.$memberToken)
            ->getJson('/api/v1/groups/'.$group->slug)
            ->assertOk()
            ->json('posts.0.can_delete');

        $this->assertTrue($ownerView);
        $this->assertTrue($memberView);
    }

    public function test_a_plain_member_cannot_delete_someone_elses_post(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);
        $one = User::factory()->create();
        $two = User::factory()->create();
        $group->members()->attach($one->id, ['role' => 'member']);
        $group->members()->attach($two->id, ['role' => 'member']);

        $post = Post::create(['user_id' => $one->id, 'group_id' => $group->id, 'body' => 'كلام']);

        [, $token] = ApiToken::issue($two);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/v1/posts/'.$post->id)
            ->assertForbidden();

        $this->assertNotNull(Post::find($post->id));
    }

    public function test_a_group_admin_deletes_a_comment_on_the_website(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);
        $member = User::factory()->create();
        $group->members()->attach($member->id, ['role' => 'member']);

        $post = Post::create(['user_id' => $member->id, 'group_id' => $group->id, 'body' => 'بوست']);
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $member->id, 'body' => 'تعليق مرفوض']);

        $this->actingAs($owner)
            ->delete(route('comments.destroy', $comment))
            ->assertRedirect();

        $this->assertNull(Comment::find($comment->id));
    }

    public function test_the_owner_of_a_page_deletes_a_comment_on_it(): void
    {
        $owner = User::factory()->create();
        $page = Page::create(['name' => 'صفحة', 'slug' => 'moderation-page', 'category' => 'general', 'owner_id' => $owner->id]);
        $reader = User::factory()->create();

        $post = Post::create(['user_id' => $owner->id, 'page_id' => $page->id, 'body' => 'خبر']);
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $reader->id, 'body' => 'تعليق']);

        $this->actingAs($owner)
            ->delete(route('comments.destroy', $comment))
            ->assertRedirect();

        $this->assertNull(Comment::find($comment->id));
    }

    public function test_the_delete_button_appears_for_the_group_admin_on_the_wall(): void
    {
        $owner = User::factory()->create(['username' => 'mod_owner']);
        $group = $this->group($owner);
        $member = User::factory()->create(['username' => 'mod_member']);
        $group->members()->attach($member->id, ['role' => 'member']);
        Post::create(['user_id' => $member->id, 'group_id' => $group->id, 'body' => 'كلام على الحيط']);

        $this->actingAs($owner)
            ->get('/groups/'.$group->slug)
            ->assertOk()
            ->assertSee(route('posts.destroy', Post::firstOrFail()), false);
    }
}
