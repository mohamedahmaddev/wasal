<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventCountdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_upcoming_event_says_how_long_is_left(): void
    {
        $host = User::factory()->create(['username' => 'count_host']);

        $event = Event::create([
            'user_id' => $host->id,
            'title' => 'قعدة بعد شوية',
            'starts_at' => now()->addHours(6),
            'privacy' => 'public',
        ]);

        $this->assertNotNull($event->startsIn());
        $this->assertStringStartsWith('بعد', $event->startsIn());
        $this->assertStringContainsString('ساع', $event->startsIn());
    }

    public function test_an_event_that_already_started_has_no_countdown(): void
    {
        $host = User::factory()->create(['username' => 'count_past']);

        $event = Event::create([
            'user_id' => $host->id,
            'title' => 'قعدة فاتت',
            'starts_at' => now()->subHour(),
            'privacy' => 'public',
        ]);

        $this->assertNull($event->startsIn());
    }

    public function test_the_events_page_shows_the_countdown(): void
    {
        $host = User::factory()->create(['username' => 'count_page']);

        $event = Event::create([
            'user_id' => $host->id,
            'title' => 'مناسبة قريبة',
            'starts_at' => now()->addHours(5),
            'privacy' => 'public',
        ]);

        $this->assertNotNull($event->startsIn());

        $this->get('/events')
            ->assertOk()
            ->assertSee('مناسبة قريبة')
            ->assertSee($event->startsIn());
    }

    public function test_the_whole_site_counts_time_on_the_clock_its_people_use(): void
    {
        $this->assertSame('Africa/Cairo', config('app.timezone'));
        $this->assertSame('Africa/Cairo', now()->timezoneName);
    }
}
