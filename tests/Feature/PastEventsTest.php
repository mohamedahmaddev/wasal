<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PastEventsTest extends TestCase
{
    use RefreshDatabase;

    private function event(string $title, string $when, array $overrides = []): Event
    {
        $host = User::factory()->create();

        return Event::create(array_merge([
            'user_id' => $host->id,
            'title' => $title,
            'starts_at' => $when === 'past' ? now()->subDays(5) : now()->addDays(5),
            'privacy' => 'public',
        ], $overrides));
    }

    public function test_the_events_page_lists_what_already_happened(): void
    {
        $this->event('مناسبة فاتت', 'past');
        $this->event('مناسبة جاية', 'upcoming');

        $this->get(route('events.index'))
            ->assertOk()
            ->assertSee('مناسبات فاتت')
            ->assertSee('مناسبة فاتت')
            ->assertSee('مناسبة جاية');
    }

    public function test_a_past_event_says_so_on_its_page(): void
    {
        $past = $this->event('مناسبة فاتت', 'past');

        $this->get(route('events.show', $past))
            ->assertOk()
            ->assertSee('المناسبة خلصت');
    }

    public function test_a_private_past_event_stays_out_of_the_list(): void
    {
        $this->event('مناسبة خاصة فاتت', 'past', ['privacy' => 'private']);

        $this->get(route('events.index'))
            ->assertOk()
            ->assertDontSee('مناسبة خاصة فاتت');
    }

    public function test_the_api_keeps_past_events_out_unless_asked(): void
    {
        $this->event('فاتت', 'past');
        $this->event('جاية', 'upcoming');
        $me = User::factory()->create();
        [, $token] = ApiToken::issue($me);

        $upcoming = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events')
            ->assertOk()
            ->json('data');

        $this->assertSame(['جاية'], array_column($upcoming, 'title'));

        $past = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events?past=1')
            ->assertOk()
            ->json('data');

        $this->assertSame(['فاتت'], array_column($past, 'title'));
    }

    public function test_the_past_list_is_newest_first(): void
    {
        $this->event('قديمة', 'past', ['starts_at' => now()->subDays(30)]);
        $this->event('حديثة', 'past', ['starts_at' => now()->subDay()]);

        $titles = array_column(
            $this->get(route('events.index'))->assertOk()->viewData('past')->pluck('title')->all(),
            null,
        );

        $this->assertSame(['حديثة', 'قديمة'], $titles);
    }
}
