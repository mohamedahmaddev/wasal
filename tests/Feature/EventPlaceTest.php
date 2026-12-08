<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventPlaceTest extends TestCase
{
    use RefreshDatabase;

    private function event(?string $place): Event
    {
        return Event::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'قعدة',
            'place' => $place,
            'starts_at' => now()->addDays(2),
            'privacy' => 'public',
        ]);
    }

    public function test_the_place_opens_in_maps(): void
    {
        $event = $this->event('شارع الجيش، الزقازيق');

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query='.urlencode('شارع الجيش، الزقازيق'), false);
    }

    public function test_an_event_without_a_place_offers_no_directions(): void
    {
        $event = $this->event(null);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertDontSee('google.com/maps');
    }
}
