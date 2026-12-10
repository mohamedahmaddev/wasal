<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The feed used to know nothing about events. One line about the next public
 * one is enough to send people to a page they never opened.
 */
class FeedNextEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_feed_shows_the_nearest_upcoming_event(): void
    {
        $me = User::factory()->create();
        Event::create(['user_id' => $me->id, 'title' => 'بعيد', 'starts_at' => now()->addDays(9), 'privacy' => 'public']);
        Event::create(['user_id' => $me->id, 'title' => 'قريب', 'starts_at' => now()->addDays(2), 'privacy' => 'public']);

        $this->actingAs($me)->get('/')
            ->assertOk()
            ->assertSee('قريب')
            ->assertSee('أقرب مناسبة');
    }

    public function test_a_private_event_never_reaches_the_feed(): void
    {
        $me = User::factory()->create();
        Event::create(['user_id' => $me->id, 'title' => 'حفلة مقفولة', 'starts_at' => now()->addDays(2), 'privacy' => 'private']);

        $this->actingAs($me)->get('/')
            ->assertOk()
            ->assertDontSee('حفلة مقفولة');
    }

    public function test_an_event_that_already_happened_is_not_the_next_one(): void
    {
        $me = User::factory()->create();
        Event::create(['user_id' => $me->id, 'title' => 'فات خلاص', 'starts_at' => now()->subDays(3), 'privacy' => 'public']);

        $this->actingAs($me)->get('/')
            ->assertOk()
            ->assertDontSee('أقرب مناسبة');
    }
}
