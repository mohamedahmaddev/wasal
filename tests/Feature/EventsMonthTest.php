<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /events/calendar: the month, one box per day. The list answers "what is
 * next"; the calendar answers "what is on the 24th".
 */
class EventsMonthTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $host, string $title, string $when, string $privacy = 'public'): Event
    {
        return Event::create([
            'user_id' => $host->id,
            'title' => $title,
            'starts_at' => \Illuminate\Support\Carbon::parse($when),
            'privacy' => $privacy,
        ]);
    }

    public function test_the_month_shows_the_days_that_have_something(): void
    {
        $me = User::factory()->create();
        $host = User::factory()->create();
        $this->event($host, 'عزومة على البحر', '2026-12-24 20:00');

        $this->actingAs($me)->get('/events/calendar?month=2026-12')
            ->assertOk()
            ->assertSee('تقويم المناسبات')
            ->assertSee('عزومة على البحر')
            ->assertSee('data-day="2026-12-24"', false);
    }

    public function test_another_month_is_empty(): void
    {
        $me = User::factory()->create();
        $host = User::factory()->create();
        $this->event($host, 'عزومة على البحر', '2026-12-24 20:00');

        $this->actingAs($me)->get('/events/calendar?month=2027-01')
            ->assertOk()
            ->assertSee(__('مفيش مناسبات في الشهر ده.'))
            ->assertDontSee('عزومة على البحر');
    }

    public function test_a_private_event_stays_off_other_peoples_calendar(): void
    {
        $me = User::factory()->create();
        $host = User::factory()->create();
        $this->event($host, 'قعدة مقفولة', '2026-12-24 20:00', 'private');

        $this->actingAs($me)->get('/events/calendar?month=2026-12')
            ->assertOk()
            ->assertDontSee('قعدة مقفولة');

        // The host still sees their own.
        $this->actingAs($host)->get('/events/calendar?month=2026-12')
            ->assertOk()
            ->assertSee('قعدة مقفولة');
    }

    public function test_picking_a_day_narrows_the_list(): void
    {
        $me = User::factory()->create();
        $host = User::factory()->create();
        $this->event($host, 'مناسبة يوم ٢٤', '2026-12-24 20:00');
        $this->event($host, 'مناسبة يوم ٣٠', '2026-12-30 18:00');

        $this->actingAs($me)->get('/events/calendar?month=2026-12&day=2026-12-24')
            ->assertOk()
            ->assertSee('مناسبة يوم ٢٤')
            ->assertDontSee('مناسبة يوم ٣٠');
    }

    public function test_a_bad_month_falls_back_to_this_one(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/events/calendar?month=not-a-month')
            ->assertOk()
            ->assertSee(now()->translatedFormat('F Y'));
    }

    public function test_the_list_links_to_the_calendar(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/events')
            ->assertOk()
            ->assertSee(route('events.month'), false);
    }

    public function test_a_picked_day_carries_into_the_new_event_form(): void
    {
        $me = User::factory()->create();
        $day = now()->startOfMonth()->addDays(23)->toDateString();
        $this->event($me, 'عزومة', $day.' 20:00:00');

        $this->actingAs($me)->get('/events/calendar?month='.now()->format('Y-m').'&day='.$day)
            ->assertOk()
            ->assertSee(route('events.create', ['date' => $day]), false);

        $this->actingAs($me)->get('/events/create?date='.$day)
            ->assertOk()
            ->assertSee('value="'.$day.'T20:00"', false);
    }

    public function test_a_junk_date_in_the_link_does_not_fill_the_form(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/events/create?date=<script>')
            ->assertOk()
            ->assertSee('name="starts_at" required value=""', false);
    }
}
