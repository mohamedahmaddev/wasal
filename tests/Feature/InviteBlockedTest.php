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

    public function test_event_comments_hide_a_blocked_persons_words(): void
    {
        $host = User::factory()->create();
        $viewer = User::factory()->create();
        $pest = User::factory()->create();
        $event = \App\Models\Event::create(['user_id' => $host->id, 'title' => 'عزومة', 'starts_at' => now()->addDays(2), 'privacy' => 'public']);
        $event->comments()->create(['user_id' => $host->id, 'body' => 'كلام المضيف']);
        $event->comments()->create(['user_id' => $pest->id, 'body' => 'كلام المحظور']);
        $viewer->blockedUsers()->attach($pest->id);

        $res = $this->withHeaders($this->headers($viewer))->getJson('/api/v1/events/'.$event->id.'/comments')->assertOk();
        $this->assertCount(1, $res->json('data'));
        $this->actingAs($viewer)->get('/events/'.$event->id)->assertOk()->assertSee('كلام المضيف')->assertDontSee('كلام المحظور');
    }

    public function test_saved_posts_drop_authors_who_are_blocked_or_went_private(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $private = User::factory()->create();
        $fine = User::factory()->create();
        $mk = fn (User $u, string $b) => \App\Models\Post::create(['user_id' => $u->id, 'body' => $b]);
        foreach ([$mk($blocked, 'كلام-محظور'), $mk($private, 'كلام-خاص'), $mk($fine, 'كلام-عادي')] as $p) {
            $me->savedPosts()->attach($p->id);
        }
        $me->blockedUsers()->attach($blocked->id);
        $private->update(['is_private' => true]);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/saved')->assertOk();
        $this->assertSame(['كلام-عادي'], collect($res->json('data'))->pluck('body')->all());
        $this->actingAs($me)->get('/saved')->assertOk()->assertSee('كلام-عادي')->assertDontSee('كلام-محظور')->assertDontSee('كلام-خاص');
    }

    public function test_group_wall_hides_posts_of_blocked_people(): void
    {
        $me = User::factory()->create();
        $pest = User::factory()->create();
        $group = Group::create(['name' => 'W', 'slug' => 'wall-g', 'privacy' => 'public', 'owner_id' => $me->id]);
        $group->members()->attach($me->id, ['role' => 'owner']);
        $group->members()->attach($pest->id, ['role' => 'member']);
        \App\Models\Post::create(['user_id' => $me->id, 'group_id' => $group->id, 'body' => 'بوست-صاحبي']);
        \App\Models\Post::create(['user_id' => $pest->id, 'group_id' => $group->id, 'body' => 'بوست-المحظور']);
        $me->blockedUsers()->attach($pest->id);

        $this->actingAs($me)->get('/groups/wall-g')->assertOk()->assertSee('بوست-صاحبي')->assertDontSee('بوست-المحظور');
        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/groups/wall-g')->assertOk();
        $this->assertStringNotContainsString('بوست-المحظور', $res->getContent());
        $this->assertStringContainsString('بوست-صاحبي', json_encode($res->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_blocked_person_cannot_ask_to_join_the_owners_private_group(): void
    {
        $owner = User::factory()->create();
        $asker = User::factory()->create();
        $group = Group::create(['name' => 'P', 'slug' => 'priv-g', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);
        $owner->blockedUsers()->attach($asker->id);

        $this->withHeaders($this->headers($asker))->postJson('/api/v1/groups/priv-g/join')->assertStatus(403);
        $this->actingAs($asker)->post('/groups/priv-g/join')->assertStatus(403);
        $this->assertSame(0, $group->joinRequests()->count());
    }

    public function test_likers_hide_blocked_people_and_respect_private_accounts(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $pest = User::factory()->create(['username' => 'liker_pest']);
        $fan = User::factory()->create(['username' => 'liker_fan']);
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'x']);
        $post->likes()->create(['user_id' => $pest->id]);
        $post->likes()->create(['user_id' => $fan->id]);
        $me->blockedUsers()->attach($pest->id);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/likes')->assertOk();
        $this->assertSame(1, $res->json('count'));
        $this->assertSame(['liker_fan'], collect($res->json('data'))->pluck('username')->all());

        $author->update(['is_private' => true]);
        $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/likes')->assertStatus(403);
    }

    public function test_comments_endpoint_hides_blocked_commenters_and_private_posts(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $pest = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'x']);
        $post->comments()->create(['user_id' => $author->id, 'body' => 'رد-عادي']);
        $post->comments()->create(['user_id' => $pest->id, 'body' => 'رد-محظور']);
        $me->blockedUsers()->attach($pest->id);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/comments')->assertOk();
        $this->assertCount(1, $res->json('data'));

        $author->update(['is_private' => true]);
        $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/comments')->assertStatus(403);
    }

    public function test_web_post_page_hides_blocked_commenters_and_404s_a_blocked_author(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $pest = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'نص-البوست']);
        $post->comments()->create(['user_id' => $author->id, 'body' => 'رد-عادي']);
        $post->comments()->create(['user_id' => $pest->id, 'body' => 'رد-محظور']);
        $me->blockedUsers()->attach($pest->id);

        $this->actingAs($me)->get('/posts/'.$post->id)->assertOk()->assertSee('رد-عادي')->assertDontSee('رد-محظور');

        $me->blockedUsers()->attach($author->id);
        $this->actingAs($me)->get('/posts/'.$post->id)->assertStatus(404);
    }

    public function test_bell_hides_notices_from_people_blocked_later_and_pages_hide_their_posts(): void
    {
        $me = User::factory()->create();
        $pest = User::factory()->create();
        $friend = User::factory()->create();
        $me->notify(new \App\Notifications\SocialActivity(message: 'اشعار-المحظور', url: '/a', kind: 'follow', actorId: $pest->id));
        $me->notify(new \App\Notifications\SocialActivity(message: 'اشعار-الصاحب', url: '/b', kind: 'follow', actorId: $friend->id));
        $me->notify(new \App\Notifications\SocialActivity(message: 'اشعار-النظام', url: '/c'));
        $me->blockedUsers()->attach($pest->id);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/notifications')->assertOk();
        $json = json_encode($res->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('اشعار-المحظور', $json);
        $this->assertStringContainsString('اشعار-الصاحب', $json);
        $this->assertStringContainsString('اشعار-النظام', $json);
        $this->actingAs($me)->get('/notifications')->assertOk()->assertDontSee('اشعار-المحظور')->assertSee('اشعار-الصاحب');

        $page = \App\Models\Page::create(['name' => 'ص', 'slug' => 'pg-blk', 'category' => 'general', 'owner_id' => $pest->id]);
        \App\Models\Post::create(['user_id' => $pest->id, 'page_id' => $page->id, 'body' => 'بوست-صفحة-محظور']);
        \App\Models\Post::create(['user_id' => $friend->id, 'page_id' => $page->id, 'body' => 'بوست-صفحة-عادي']);
        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/pages/pg-blk')->assertOk();
        $json = json_encode($res->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('بوست-صفحة-محظور', $json);
        $this->assertStringContainsString('بوست-صفحة-عادي', $json);
        $this->actingAs($me)->get('/pages/pg-blk')->assertOk()->assertDontSee('بوست-صفحة-محظور');
    }

    public function test_feed_and_profile_cards_do_not_show_a_blocked_persons_comment(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create(['username' => 'card_author']);
        $pest = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'بوست-الكارت']);
        $post->comments()->create(['user_id' => $pest->id, 'body' => 'تعليق-محظور-في-الكارت']);
        $post->comments()->create(['user_id' => $author->id, 'body' => 'تعليق-عادي-في-الكارت']);
        $me->blockedUsers()->attach($pest->id);

        $this->actingAs($me)->get('/explore')->assertOk()
            ->assertSee('بوست-الكارت')
            ->assertSee('تعليق-عادي-في-الكارت')
            ->assertDontSee('تعليق-محظور-في-الكارت');

        $this->actingAs($me)->get('/@card_author')->assertOk()
            ->assertDontSee('تعليق-محظور-في-الكارت');
    }
    public function test_follow_requests_from_blocked_people_disappear_and_cannot_be_accepted(): void
    {
        $owner = User::factory()->create(['is_private' => true]);
        $asker = User::factory()->create(['username' => 'req_asker']);
        $friend = User::factory()->create(['username' => 'req_friend']);
        $owner->followRequests()->attach([$asker->id, $friend->id]);
        $owner->blockedUsers()->attach($asker->id);

        $this->actingAs($owner)->get('/follow-requests')->assertOk()
            ->assertSee('req_friend')->assertDontSee('req_asker');

        $res = $this->withHeaders($this->headers($owner))->getJson('/api/v1/follow-requests')->assertOk();
        $this->assertSame(1, $res->json('total'));

        $this->actingAs($owner)->post('/follow-requests/'.$asker->id.'/accept')->assertStatus(404);
        $this->withHeaders($this->headers($owner))->postJson('/api/v1/follow-requests/req_asker/accept')->assertStatus(404);
        $this->assertFalse($asker->isFollowing($owner));

        $this->actingAs($owner)->post('/follow-requests/'.$friend->id.'/accept')->assertRedirect();
        $this->assertTrue($friend->isFollowing($owner));
    }
    public function test_a_private_posts_old_versions_stay_private(): void
    {
        $author = User::factory()->create(['is_private' => true]);
        $stranger = User::factory()->create();
        $fan = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'الجديد']);
        $post->revisions()->create(['body' => 'الكلام-القديم-الخاص']);
        $fan->following()->attach($author->id);

        $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/posts/'.$post->id.'/revisions')
            ->assertStatus(403);

        $res = $this->withHeaders($this->headers($fan))
            ->getJson('/api/v1/posts/'.$post->id.'/revisions')
            ->assertOk();
        $this->assertSame('الكلام-القديم-الخاص', $res->json('data.0.body'));
    }

    public function test_reposters_list_hides_blocked_people_and_keeps_private_posts_shut(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $pest = User::factory()->create(['username' => 'rep_pest']);
        $fan = User::factory()->create(['username' => 'rep_fan']);
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'بوست-الريبوست']);
        foreach ([$pest, $fan] as $person) {
            \App\Models\Post::create(['user_id' => $person->id, 'repost_of_id' => $post->id, 'body' => '']);
        }
        $me->blockedUsers()->attach($pest->id);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/reposters')->assertOk();
        $this->assertSame(1, $res->json('count'));
        $this->assertSame(['rep_fan'], collect($res->json('data'))->pluck('username')->all());

        $this->actingAs($me)->get('/posts/'.$post->id)->assertOk()
            ->assertSee('عملوا ريبوست')->assertSee('rep_fan')->assertDontSee('rep_pest');

        $author->update(['is_private' => true]);
        $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/reposters')->assertStatus(403);
    }

    public function test_the_profile_says_whether_this_person_takes_a_message(): void
    {
        $me = User::factory()->create();
        $open = User::factory()->create(['username' => 'msg_open']);
        $shut = User::factory()->create(['username' => 'msg_shut', 'message_privacy' => 'off']);
        $blocked = User::factory()->create(['username' => 'msg_blocked']);
        $me->blockedUsers()->attach($blocked->id);

        $this->withHeaders($this->headers($me))->getJson('/api/v1/users/msg_open')->assertOk()
            ->assertJsonPath('data.can_message', true);
        $this->withHeaders($this->headers($me))->getJson('/api/v1/users/msg_shut')->assertOk()
            ->assertJsonPath('data.can_message', false);
        // A blocked pair never gets there: the profile itself is a 404.
        $this->withHeaders($this->headers($me))->getJson('/api/v1/users/msg_blocked')->assertStatus(404);
    }

    public function test_the_full_likers_page_follows_the_same_rules_as_the_row(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $pest = User::factory()->create(['username' => 'page_pest']);
        $fan = User::factory()->create(['username' => 'page_fan']);
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'بوست-اللايكات']);
        foreach ([$pest, $fan] as $person) {
            $post->likes()->create(['user_id' => $person->id]);
        }
        $me->blockedUsers()->attach($pest->id);

        $this->actingAs($me)->get('/posts/'.$post->id.'/likes')->assertOk()
            ->assertSee('page_fan')->assertDontSee('page_pest');

        // The post page points at that list from its likes row.
        $this->actingAs($me)->get('/posts/'.$post->id)->assertOk()
            ->assertSee(route('posts.likes', $post, false), false);

        $author->update(['is_private' => true]);
        $this->actingAs($me)->get('/posts/'.$post->id.'/likes')->assertStatus(403);
    }

    public function test_the_full_reposters_page_follows_the_same_rules(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $pest = User::factory()->create(['username' => 'rep_page_pest']);
        $fan = User::factory()->create(['username' => 'rep_page_fan']);
        $post = \App\Models\Post::create(['user_id' => $author->id, 'body' => 'بوست-ريبوست-صفحة']);
        foreach ([$pest, $fan] as $person) {
            \App\Models\Post::create(['user_id' => $person->id, 'repost_of_id' => $post->id, 'body' => '']);
        }
        $me->blockedUsers()->attach($pest->id);

        $this->actingAs($me)->get('/posts/'.$post->id.'/reposts')->assertOk()
            ->assertSee('rep_page_fan')->assertDontSee('rep_page_pest');

        $this->actingAs($me)->get('/posts/'.$post->id)->assertOk()
            ->assertSee(route('posts.reposts', $post, false), false);

        $author->update(['is_private' => true]);
        $this->actingAs($me)->get('/posts/'.$post->id.'/reposts')->assertStatus(403);
    }

    public function test_the_profile_says_when_i_am_the_one_who_blocked_them(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'blk_other']);

        $this->withHeaders($this->headers($me))->getJson('/api/v1/users/blk_other')->assertOk()
            ->assertJsonPath('data.blocked_by_me', false);

        $me->blockedUsers()->attach($other->id);

        // A blocked pair gets a 404 from the profile, which is the block itself
        // talking; the flag exists for the moment the phone blocks from a profile.
        $this->withHeaders($this->headers($me))->getJson('/api/v1/users/blk_other')->assertStatus(404);
        $this->assertTrue($me->hasBlocked($other));
    }
}
