<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationFilterTest extends TestCase
{
    use RefreshDatabase;

    /** The owner of a post with one like, one comment and one follow waiting in the bell. */
    private function bell(): array
    {
        $me = User::factory()->create(['username' => 'bell_me']);
        $other = User::factory()->create(['username' => 'bell_other', 'name' => 'سارة']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست الإشعارات']);

        $this->actingAs($other)->post(route('posts.like', $post));
        $this->actingAs($other)->post(route('posts.comments.store', $post), ['body' => 'تعليق للفلتر']);
        $this->actingAs($other)->post(route('users.follow', $me));

        return [$me, $post];
    }

    public function test_the_bell_can_be_narrowed_to_one_kind_of_activity(): void
    {
        [$me] = $this->bell();

        $this->assertSame(3, $me->fresh()->notifications()->count());

        $likes = $this->actingAs($me)->get(route('notifications', ['type' => 'like']))->assertOk()->getContent();
        $this->assertStringContainsString('عمل لايك', $likes);
        $this->assertStringNotContainsString('علّق على البوست', $likes);
        $this->assertStringNotContainsString('بدأ يتابعك', $likes);

        $comments = $this->actingAs($me)->get(route('notifications', ['type' => 'comment']))->assertOk()->getContent();
        $this->assertStringContainsString('علّق على البوست', $comments);
        $this->assertStringNotContainsString('عمل لايك', $comments);

        $follows = $this->actingAs($me)->get(route('notifications', ['type' => 'follow']))->assertOk()->getContent();
        $this->assertStringContainsString('بدأ يتابعك', $follows);
        $this->assertStringNotContainsString('علّق على البوست', $follows);

        // A kind nobody wrote is not a filter: the whole bell shows.
        $all = $this->actingAs($me)->get(route('notifications', ['type' => 'nonsense']))->assertOk()->getContent();
        $this->assertStringContainsString('عمل لايك', $all);
        $this->assertStringContainsString('بدأ يتابعك', $all);
    }

    public function test_the_unread_switch_leaves_out_what_was_read(): void
    {
        [$me] = $this->bell();

        $read = $me->fresh()->notifications()->get()->first(fn ($n) => ($n->data['kind'] ?? null) === 'follow');
        $read->markAsRead();

        $unread = $this->actingAs($me)->get(route('notifications', ['unread' => 1]))->assertOk()->getContent();
        $this->assertStringNotContainsString((string) $read->data['message'], $unread);
        $this->assertSame(2, $me->fresh()->unreadNotifications()->count());

        // Both switches at once.
        $both = $this->actingAs($me)->get(route('notifications', ['type' => 'like', 'unread' => 1]))->assertOk()->getContent();
        $this->assertStringContainsString('عمل لايك', $both);
        $this->assertStringNotContainsString('بدأ يتابعك', $both);
    }

    public function test_the_api_carries_the_kind_and_takes_the_same_filter(): void
    {
        [$me] = $this->bell();
        [, $plain] = ApiToken::issue($me);

        $rows = $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/notifications?type=comment')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame('comment', $rows[0]['kind']);
        $this->assertStringContainsString('علّق على البوست', $rows[0]['message']);
    }
}
