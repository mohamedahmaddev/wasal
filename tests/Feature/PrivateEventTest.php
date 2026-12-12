<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A private event is for the host and the people they invited. The invite is
 * the only door: a guessed id must not open it, and an invited person must be
 * able to read it and answer, on the website and in the app.
 */
class PrivateEventTest extends TestCase
{
    use RefreshDatabase;

    private function privateEvent(User $host): Event
    {
        return Event::create([
            'user_id' => $host->id,
            'title' => 'لمة العيلة',
            'description' => 'عند البيت',
            'place' => 'الزقازيق',
            'starts_at' => now()->addDays(2)->startOfHour(),
            'privacy' => 'private',
        ]);
    }

    public function test_a_stranger_cannot_open_or_join_a_private_event(): void
    {
        $host = User::factory()->create();
        $event = $this->privateEvent($host);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/events/'.$event->id)->assertNotFound();
        $this->actingAs($stranger)->post('/events/'.$event->id.'/join')->assertNotFound();
        $this->assertNull($event->statusFor($stranger));

        [, $token] = ApiToken::issue($stranger);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events/'.$event->id)
            ->assertNotFound();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/join')
            ->assertNotFound();

        $this->assertNull($event->fresh()->statusFor($stranger));
    }

    public function test_the_invited_person_opens_the_event_and_answers_it(): void
    {
        $host = User::factory()->create();
        $event = $this->privateEvent($host);
        $guest = User::factory()->create();

        $event->invites()->create(['inviter_id' => $host->id, 'invited_id' => $guest->id]);

        $this->actingAs($guest)->get('/events/'.$event->id)->assertOk()->assertSee('لمة العيلة');

        [, $token] = ApiToken::issue($guest);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events/'.$event->id)
            ->assertOk()
            ->assertJsonPath('data.title', 'لمة العيلة');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/join', ['status' => 'going'])
            ->assertOk();

        $this->assertSame('going', $event->fresh()->statusFor($guest));
    }

    public function test_an_invitation_puts_the_event_on_my_own_lists(): void
    {
        $host = User::factory()->create();
        $event = $this->privateEvent($host);
        $guest = User::factory()->create();

        $event->invites()->create(['inviter_id' => $host->id, 'invited_id' => $guest->id]);

        $this->actingAs($guest)->get('/events')->assertOk()->assertSee('لمة العيلة');

        [, $token] = ApiToken::issue($guest);

        $titles = collect($this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events')
            ->assertOk()
            ->json('data'))->pluck('title');

        $this->assertTrue($titles->contains('لمة العيلة'));
    }

    public function test_a_public_event_still_opens_for_anyone(): void
    {
        $host = User::factory()->create();
        $event = Event::create([
            'user_id' => $host->id,
            'title' => 'ماتش في النادي',
            'starts_at' => now()->addDays(2)->startOfHour(),
            'privacy' => 'public',
        ]);

        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/events/'.$event->id)->assertOk();

        [, $token] = ApiToken::issue($stranger);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/events/'.$event->id)
            ->assertOk();
    }
}
