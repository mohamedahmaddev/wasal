<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Message;
use App\Models\Page;
use App\Models\Post;
use App\Models\ProfileView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The fences around other people's things, checked from the phone's side of the
 * API and compared with what the website does with the same request.
 */
class AuthorizationProbeTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_a_private_group_opens_but_shows_nothing_inside(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $group = Group::create(['name' => 'سري', 'slug' => 'sirri', 'owner_id' => $owner->id, 'privacy' => 'private']);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'جوه الجروب']);

        $body = $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/groups/'.$group->slug)
            ->assertOk()
            ->json();

        $this->assertFalse($body['can_see']);
        $this->assertSame([], $body['posts']);
        $this->assertSame([], $body['members']);
    }

    public function test_a_public_group_shows_its_posts(): void
    {
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'عام', 'slug' => 'aam', 'owner_id' => $owner->id, 'privacy' => 'public']);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'بوست']);

        $body = $this->withHeaders($this->headers($owner))
            ->getJson('/api/v1/groups/'.$group->slug)
            ->assertOk()
            ->json();

        $this->assertTrue($body['can_see']);
        $this->assertCount(1, $body['posts']);
    }

    public function test_opening_a_chat_with_a_stranger_never_shows_their_other_conversations(): void
    {
        $a = User::factory()->create(['message_privacy' => 'everyone']);
        $b = User::factory()->create(['message_privacy' => 'everyone']);
        $stranger = User::factory()->create();
        Message::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'body' => 'كلام بين اتنين', 'kind' => 'text']);

        $body = $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/chats/'.$a->username.'/messages')
            ->assertOk()
            ->json();

        $this->assertSame([], $body['data']);
    }

    public function test_a_private_accounts_post_is_shut_on_the_api_and_on_the_website(): void
    {
        $author = User::factory()->create(['is_private' => true]);
        $stranger = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'ليا أنا']);

        $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/posts/'.$post->id)
            ->assertStatus(403);

        $this->actingAs($stranger)->get('/posts/'.$post->id)->assertStatus(403);
    }

    public function test_only_the_owner_can_post_on_a_page(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $page = Page::create(['name' => 'صفحة', 'slug' => 'safha2', 'owner_id' => $owner->id]);

        $this->withHeaders($this->headers($other))
            ->postJson('/api/v1/pages/'.$page->slug.'/posts', ['body' => 'حاجة'])
            ->assertStatus(403);
    }

    public function test_a_non_admin_cannot_open_the_admin_area(): void
    {
        $me = User::factory()->create(['is_admin' => false]);

        $this->actingAs($me)->get('/admin')->assertStatus(403);
    }

    public function test_visitors_are_only_mine(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $third = User::factory()->create();
        // $third looked at $other's profile, nobody looked at mine.
        ProfileView::create(['viewer_id' => $third->id, 'viewed_id' => $other->id, 'viewed_on' => now()->toDateString()]);

        $mine = $this->withHeaders($this->headers($me))->getJson('/api/v1/visitors')->assertOk()->json();
        $ids = collect($mine['data'] ?? [])->pluck('user.id')->all();
        $this->assertSame([], $ids);

        $theirs = $this->withHeaders($this->headers($other))->getJson('/api/v1/visitors')->assertOk()->json();
        $theirIds = collect($theirs['data'] ?? [])->pluck('user.id')->all();
        $this->assertSame([$third->id], $theirIds);
    }

    public function test_a_private_accounts_stories_stay_shut(): void
    {
        $private = User::factory()->create(['is_private' => true]);
        $stranger = User::factory()->create();

        $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/users/'.$private->username.'/stories')
            ->assertStatus(404);
    }

    public function test_a_blocked_person_cannot_open_my_post(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $me->blockedUsers()->attach($blocked->id);
        $post = Post::create(['user_id' => $me->id, 'body' => 'حاجة']);

        $this->withHeaders($this->headers($blocked))
            ->getJson('/api/v1/posts/'.$post->id)
            ->assertStatus(404);
    }
}
