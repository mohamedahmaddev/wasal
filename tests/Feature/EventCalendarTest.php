<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $overrides = []): Event
    {
        $host = User::factory()->create();

        return Event::create(array_merge([
            'user_id' => $host->id,
            'title' => 'عزومة الجمعة',
            'description' => 'هنتجمع في البيت',
            'place' => 'الزقازيق',
            'starts_at' => now()->addDays(3)->startOfHour(),
            'privacy' => 'public',
        ], $overrides));
    }

    public function test_a_guest_can_download_the_calendar_file(): void
    {
        $event = $this->event();

        $response = $this->get(route('events.calendar', $event));

        $response->assertOk();
        $this->assertStringStartsWith('text/calendar', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'attachment; filename="wasal-event-'.$event->id.'.ics"',
            (string) $response->headers->get('Content-Disposition'),
        );
    }

    public function test_the_file_carries_the_event_details_in_utc(): void
    {
        $event = $this->event();
        $body = $this->get(route('events.calendar', $event))->getContent();

        $this->assertStringContainsString('BEGIN:VCALENDAR', $body);
        $this->assertStringContainsString('END:VCALENDAR', $body);
        $this->assertStringContainsString('SUMMARY:'.$event->title, $body);
        $this->assertStringContainsString('LOCATION:'.$event->place, $body);
        $this->assertStringContainsString('DTSTART:'.$event->starts_at->copy()->utc()->format('Ymd\THis\Z'), $body);
        // No end time means two hours later, not an all-day block.
        $this->assertStringContainsString(
            'DTEND:'.$event->starts_at->copy()->addHours(2)->utc()->format('Ymd\THis\Z'),
            $body,
        );
        $this->assertStringContainsString('UID:wasal-event-'.$event->id.'@', $body);
    }

    public function test_it_uses_the_real_end_when_the_host_set_one(): void
    {
        $event = $this->event(['ends_at' => now()->addDays(3)->startOfHour()->addHours(5)]);
        $body = $this->get(route('events.calendar', $event))->getContent();

        $this->assertStringContainsString(
            'DTEND:'.$event->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            $body,
        );
    }

    public function test_a_comma_in_the_title_does_not_break_the_file(): void
    {
        $event = $this->event(['title' => 'غدا, وشاي; ومشوار']);
        $body = $this->get(route('events.calendar', $event))->getContent();

        $this->assertStringContainsString('SUMMARY:غدا\, وشاي\; ومشوار', $body);
    }

    public function test_long_lines_are_folded(): void
    {
        $event = $this->event(['description' => str_repeat('كلام كتير عن المناسبة ', 20)]);
        $body = $this->get(route('events.calendar', $event))->getContent();

        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'a calendar line is longer than the format allows');
        }
    }

    public function test_a_private_event_is_hidden_from_strangers_but_not_from_the_host(): void
    {
        $event = $this->event(['privacy' => 'private']);

        $this->get(route('events.calendar', $event))->assertNotFound();
        $this->actingAs($event->host)->get(route('events.calendar', $event))->assertOk();
    }

    public function test_the_event_page_offers_the_download(): void
    {
        $event = $this->event();

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee(route('events.calendar', $event), false);
    }
}
