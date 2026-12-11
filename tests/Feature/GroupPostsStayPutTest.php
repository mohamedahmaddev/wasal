<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What someone writes inside a group or on a page stays there. It used to ride
 * along into the author's followers' feed and onto their profile, which handed
 * a closed group's words to people the group never let in.
 */
class GroupPostsStayPutTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_group_post_does_not_ride_into_a_followers_feed(): void
    {
        $author = User::factory()->create();
        $follower = User::factory()->create();
        $follower->following()->attach($author->id);

        $group = Group::create(['name' => 'جروب مقفول', 'slug' => 'closed-one', 'privacy' => 'private', 'owner_id' => $author->id]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'سر الجروب']);
        Post::create(['user_id' => $author->id, 'body' => 'بوست عادي']);

        $this->actingAs($follower)->get('/')->assertOk()->assertSee('بوست عادي')->assertDontSee('سر الجروب');
        $this->actingAs($follower)->get('/explore')->assertOk()->assertDontSee('سر الجروب');
    }

    public function test_a_group_post_is_not_on_the_authors_profile(): void
    {
        $author = User::factory()->create(['username' => 'group_author']);
        $group = Group::create(['name' => 'جروب', 'slug' => 'closed-two', 'privacy' => 'private', 'owner_id' => $author->id]);
        Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'جوه الجروب']);
        Post::create(['user_id' => $author->id, 'body' => 'على البروفايل']);

        $this->get('/@group_author')->assertOk()->assertSee('على البروفايل')->assertDontSee('جوه الجروب');
    }

    public function test_a_page_post_stays_on_the_page(): void
    {
        $owner = User::factory()->create(['username' => 'page_owner']);
        $follower = User::factory()->create();
        $follower->following()->attach($owner->id);
        $page = Page::create(['name' => 'صفحة', 'slug' => 'a-page', 'category' => 'business', 'owner_id' => $owner->id]);
        Post::create(['user_id' => $owner->id, 'page_id' => $page->id, 'body' => 'كلام الصفحة']);

        $this->actingAs($follower)->get('/')->assertOk()->assertDontSee('كلام الصفحة');
        $this->get('/@page_owner')->assertOk()->assertDontSee('كلام الصفحة');
    }

    public function test_a_non_member_cannot_pass_a_closed_group_post_on(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();
        $group = Group::create(['name' => 'جروب مقفول', 'slug' => 'closed-three', 'privacy' => 'private', 'owner_id' => $author->id]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        $post = Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'كلام مقفول']);

        $this->actingAs($stranger)->postJson('/posts/'.$post->id.'/repost')->assertForbidden();
        $this->actingAs($stranger)->postJson('/posts/'.$post->id.'/like')->assertForbidden();
        $this->actingAs($stranger)->postJson('/posts/'.$post->id.'/save')->assertForbidden();
    }

    public function test_a_hashtag_does_not_hand_out_a_closed_group_post(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();
        $group = Group::create(['name' => 'جروب مقفول', 'slug' => 'closed-four', 'privacy' => 'private', 'owner_id' => $author->id]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'سر #مقفول']);

        $hashtag = \App\Models\Hashtag::firstOrCreate(['name' => 'مقفول']);

        $this->actingAs($stranger)->get('/hashtags/'.$hashtag->name)->assertOk()->assertDontSee('سر #مقفول');
    }
}
