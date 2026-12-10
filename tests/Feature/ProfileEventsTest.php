<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The profile's third tab: what this person is hosting. Before it, an event
 * was only findable from the events list, never from the person who made it.
 */
class ProfileEventsTest extends TestCase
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

    public function test_the_events_tab_lists_what_they_host(): void
    {
        $me = User::factory()->create();
        $this->event($me, 'فطار مع الأصحاب', now()->addDays(3)->format('Y-m-d').' 20:00:00');

        $this->actingAs($me)->get('/@'.$me->username.'?tab=events')
            ->assertOk()
            ->assertSee('فطار مع الأصحاب')
            ->assertSee('data-profile-tab="events"', false);
    }

    public function test_an_empty_profile_says_so(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/@'.$me->username.'?tab=events')
            ->assertOk()
            ->assertSee('مفيش مناسبات لسه.');
    }

    public function test_a_private_event_stays_with_its_host(): void
    {
        $host = User::factory()->create();
        $other = User::factory()->create();
        $this->event($host, 'حفلة مقفولة', now()->addDays(4)->format('Y-m-d').' 21:00:00', 'private');

        $this->actingAs($host)->get('/@'.$host->username.'?tab=events')
            ->assertOk()
            ->assertSee('حفلة مقفولة');

        $this->actingAs($other)->get('/@'.$host->username.'?tab=events')
            ->assertOk()
            ->assertDontSee('حفلة مقفولة');
    }

    public function test_the_api_gives_the_app_the_same_list(): void
    {
        $host = User::factory()->create();
        $me = User::factory()->create();
        [, $token] = ApiToken::issue($me);
        $this->event($host, 'ورشة تصوير', now()->addDays(5)->format('Y-m-d').' 19:00:00');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/users/'.$host->username.'/events')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'ورشة تصوير');
    }

    public function test_the_api_hides_a_private_event_from_everyone_else(): void
    {
        $host = User::factory()->create();
        $me = User::factory()->create();
        [, $token] = ApiToken::issue($me);
        $this->event($host, 'عزومة خاصة', now()->addDays(6)->format('Y-m-d').' 19:00:00', 'private');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/users/'.$host->username.'/events')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
