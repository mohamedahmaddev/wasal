<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SocialActivity;
use App\Services\NotificationPrefs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every bell entry passes the same gate, including the ones built by hand
 * rather than through the listener: the kind the reader turned off, a person
 * they muted, and a block either way.
 */
class BellRespectsSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $to, ?User $from, string $kind = 'event'): void
    {
        $to->notify(new SocialActivity(
            message: 'حاجة حصلت',
            url: '/events/1',
            kind: $kind,
            actorId: $from?->id,
        ));
    }

    public function test_an_entry_arrives_when_nothing_is_turned_off(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->notify($me, $other);

        $this->assertSame(1, $me->notifications()->count());
    }

    public function test_a_muted_kind_writes_nothing(): void
    {
        $me = User::factory()->create();
        NotificationPrefs::setMuted($me, ['events']);

        $this->notify($me, User::factory()->create());

        $this->assertSame(0, $me->notifications()->count());
    }

    public function test_a_muted_person_writes_nothing(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->mutedUsers()->attach($other->id);

        $this->notify($me, $other);

        $this->assertSame(0, $me->notifications()->count());
    }

    public function test_a_block_writes_nothing_in_either_direction(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->blockedUsers()->attach($other->id);

        $this->notify($me, $other);
        $this->notify($other, $me);

        $this->assertSame(0, $me->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
    }

    public function test_an_event_reminder_honours_the_events_switch(): void
    {
        $host = User::factory()->create();
        $guest = User::factory()->create();
        NotificationPrefs::setMuted($guest, ['events']);

        $event = \App\Models\Event::create([
            'user_id' => $host->id,
            'title' => 'قعدة بكرة',
            'starts_at' => now()->addHours(20),
            'privacy' => 'public',
        ]);
        $event->attendees()->create(['user_id' => $guest->id, 'status' => 'going']);

        app(\App\Services\EventReminders::class)->run();

        $this->assertSame(0, $guest->notifications()->count());
    }
}
