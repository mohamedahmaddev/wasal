<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\EventReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The people going hear about the event the day before, once. */
class EventReminderTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $host, string $when = '+10 hours'): Event
    {
        return Event::create([
            'user_id' => $host->id,
            'title' => 'قعدة بكره',
            'starts_at' => now()->modify($when),
            'privacy' => 'public',
        ]);
    }

    public function test_everyone_going_is_told_once(): void
    {
        $host = User::factory()->create(['username' => 'remind_host']);
        $guest = User::factory()->create(['username' => 'remind_guest']);
        $event = $this->event($host);

        $event->attendees()->create(['user_id' => $host->id, 'status' => 'going']);
        $event->attendees()->create(['user_id' => $guest->id, 'status' => 'going']);

        $this->assertSame(2, app(EventReminders::class)->run());
        $this->assertSame(1, $host->fresh()->notifications()->count());
        $this->assertSame(1, $guest->fresh()->notifications()->count());

        // A second run finds nothing left to remind.
        $this->assertSame(0, app(EventReminders::class)->run());
        $this->assertSame(1, $guest->fresh()->notifications()->count());
    }

    public function test_interested_people_and_far_events_are_left_alone(): void
    {
        $host = User::factory()->create(['username' => 'remind_host_two']);
        $maybe = User::factory()->create(['username' => 'remind_maybe']);
        $soon = $this->event($host);
        $later = $this->event($host, '+3 days');

        $soon->attendees()->create(['user_id' => $maybe->id, 'status' => 'interested']);
        $later->attendees()->create(['user_id' => $host->id, 'status' => 'going']);

        $this->assertSame(0, app(EventReminders::class)->run());
        $this->assertSame(0, $maybe->fresh()->notifications()->count());
        $this->assertSame(0, $host->fresh()->notifications()->count());
    }

    public function test_a_page_request_runs_the_reminders_but_only_once_per_tick(): void
    {
        $host = User::factory()->create(['username' => 'remind_host_three']);
        $event = $this->event($host);
        $event->attendees()->create(['user_id' => $host->id, 'status' => 'going']);

        $this->get('/login')->assertOk();
        $this->assertSame(1, $host->fresh()->notifications()->count());

        $this->get('/login')->assertOk();
        $this->assertSame(1, $host->fresh()->notifications()->count());
    }
}
