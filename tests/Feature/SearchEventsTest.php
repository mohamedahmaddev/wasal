<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A public event still ahead is something people search for; a past one is not. */
class SearchEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_upcoming_public_event_shows_in_search_and_a_past_one_does_not(): void
    {
        $host = User::factory()->create();
        $me = User::factory()->create();

        Event::create(['user_id' => $host->id, 'title' => 'حفلة الشاطئ', 'starts_at' => now()->addDays(5), 'privacy' => 'public']);
        Event::create(['user_id' => $host->id, 'title' => 'حفلة فاتت', 'starts_at' => now()->subDays(5), 'privacy' => 'public']);
        Event::create(['user_id' => $host->id, 'title' => 'حفلة سرية', 'starts_at' => now()->addDays(5), 'privacy' => 'private']);

        $this->actingAs($me)->get('/search?q='.urlencode('حفلة').'&type=events')
            ->assertOk()
            ->assertSee('حفلة الشاطئ')
            ->assertDontSee('حفلة فاتت')
            ->assertDontSee('حفلة سرية');
    }

    public function test_the_events_tab_is_offered_next_to_the_others(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/search?q='.urlencode('حفلة'))
            ->assertOk()
            ->assertSee('type=events', false);
    }
}
