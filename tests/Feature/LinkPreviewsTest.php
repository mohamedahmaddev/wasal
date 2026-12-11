<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A link shared into WhatsApp should say what it is, not arrive as a bare URL. */
class LinkPreviewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_event_carries_a_link_preview(): void
    {
        $owner = User::factory()->create();
        $event = Event::create([
            'user_id' => $owner->id,
            'title' => 'عزومة الساحل',
            'starts_at' => now()->addDays(3),
            'privacy' => 'public',
        ]);

        $this->get('/events/'.$event->id)->assertOk()
            ->assertSee('property="og:title" content="عزومة الساحل"', false)
            ->assertSee('property="og:url" content="'.route('events.show', $event).'"', false);
    }
}
