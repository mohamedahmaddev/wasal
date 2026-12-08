<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EventCommentTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $host, array $overrides = []): Event
    {
        return Event::create(array_merge([
            'user_id' => $host->id,
            'title' => 'عزومة الجمعة',
            'starts_at' => now()->addDays(3),
            'privacy' => 'public',
        ], $overrides));
    }

    public function test_a_guest_sees_the_comments_on_a_public_event(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        $event->comments()->create(['user_id' => $host->id, 'body' => 'هنجتمع الساعة ٨']);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('هنجتمع الساعة ٨');
    }

    public function test_a_logged_in_user_can_write_a_comment(): void
    {
        $host = User::factory()->create();
        $guest = User::factory()->create();
        $event = $this->event($host);

        $this->actingAs($guest)
            ->post(route('events.comment', $event), ['body' => 'أنا جاي ومعايا صاحبي'])
            ->assertRedirect();

        $this->assertDatabaseHas('event_comments', [
            'event_id' => $event->id,
            'user_id' => $guest->id,
            'body' => 'أنا جاي ومعايا صاحبي',
        ]);
    }

    public function test_the_host_hears_about_a_comment_but_not_about_their_own(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $guest = User::factory()->create();
        $event = $this->event($host);

        $this->actingAs($guest)->post(route('events.comment', $event), ['body' => 'سؤال']);
        Notification::assertSentTo($host, SocialActivity::class);

        Notification::fake();
        $this->actingAs($host)->post(route('events.comment', $event), ['body' => 'رد']);
        Notification::assertNothingSent();
    }

    public function test_a_comment_needs_some_text(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);

        $this->actingAs($host)
            ->post(route('events.comment', $event), ['body' => ''])
            ->assertSessionHasErrors('body');
    }

    public function test_a_private_event_turns_away_strangers(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();
        $event = $this->event($host, ['privacy' => 'private']);

        $this->actingAs($stranger)
            ->post(route('events.comment', $event), ['body' => 'أنا مين'])
            ->assertForbidden();
    }

    public function test_the_writer_and_the_host_can_delete_but_a_stranger_cannot(): void
    {
        $host = User::factory()->create();
        $writer = User::factory()->create();
        $stranger = User::factory()->create();
        $event = $this->event($host);

        $mine = $event->comments()->create(['user_id' => $writer->id, 'body' => 'أول تعليق']);
        $this->actingAs($stranger)
            ->delete(route('events.uncomment', [$event, $mine]))
            ->assertForbidden();

        $this->actingAs($writer)
            ->delete(route('events.uncomment', [$event, $mine]))
            ->assertRedirect();
        $this->assertDatabaseMissing('event_comments', ['id' => $mine->id]);

        $theirs = $event->comments()->create(['user_id' => $writer->id, 'body' => 'تاني تعليق']);
        $this->actingAs($host)
            ->delete(route('events.uncomment', [$event, $theirs]))
            ->assertRedirect();
        $this->assertDatabaseMissing('event_comments', ['id' => $theirs->id]);
    }

    public function test_a_comment_from_another_event_cannot_be_deleted_through_this_one(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        $other = $this->event($host, ['title' => 'مناسبة تانية']);
        $comment = $other->comments()->create(['user_id' => $host->id, 'body' => 'بعيد']);

        $this->actingAs($host)
            ->delete(route('events.uncomment', [$event, $comment]))
            ->assertNotFound();
    }

    public function test_the_api_lists_writes_and_deletes_comments(): void
    {
        $host = User::factory()->create();
        $guest = User::factory()->create();
        $event = $this->event($host);
        $event->comments()->create(['user_id' => $host->id, 'body' => 'موجود من الأول']);

        [, $token] = ApiToken::issue($guest);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/v1/events/{$event->id}/comments")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'موجود من الأول')
            ->assertJsonPath('data.0.mine', false);

        $created = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/events/{$event->id}/comments", ['body' => 'من التطبيق'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'من التطبيق')
            ->assertJsonPath('data.mine', true)
            ->json('data.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson("/api/v1/events/{$event->id}/comments/{$created}")
            ->assertOk();

        $this->assertDatabaseMissing('event_comments', ['id' => $created]);
    }

    public function test_the_events_list_says_how_many_comments_there_are(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        $event->comments()->create(['user_id' => $host->id, 'body' => 'أول']);
        $event->comments()->create(['user_id' => $host->id, 'body' => 'تاني']);

        $this->get(route('events.index'))
            ->assertOk()
            ->assertSee('تعليقات: 2');
    }

    public function test_the_api_counts_the_comments_on_an_event(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        $event->comments()->create(['user_id' => $host->id, 'body' => 'واحد']);

        [, $token] = ApiToken::issue($host);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/v1/events/{$event->id}")
            ->assertOk()
            ->assertJsonPath('data.comments', 1);
    }

    public function test_the_api_hides_a_private_event_from_strangers(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();
        $event = $this->event($host, ['privacy' => 'private']);
        [, $token] = ApiToken::issue($stranger);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/v1/events/{$event->id}/comments")
            ->assertNotFound();
    }
}
