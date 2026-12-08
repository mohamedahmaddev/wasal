<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An event is a date, a place and the people who said they are coming. */
class EventTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(User $host, array $overrides = []): Event
    {
        $this->actingAs($host)->post(route('events.store'), array_merge([
            'title' => 'قعدة أصحاب',
            'description' => 'قعدة على القهوة',
            'place' => 'الزقازيق',
            'starts_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        ], $overrides))->assertRedirect();

        return Event::latest('id')->firstOrFail();
    }

    public function test_the_host_is_going_from_the_start(): void
    {
        $host = User::factory()->create(['username' => 'event_host']);

        $event = $this->makeEvent($host);

        $this->assertSame(1, $event->going()->count());
        $this->assertSame('going', $event->statusFor($host));
        $this->assertTrue($event->isHostedBy($host));
    }

    public function test_the_list_shows_upcoming_public_events_only(): void
    {
        $host = User::factory()->create(['username' => 'event_host_two']);
        $this->makeEvent($host, ['title' => 'قاعدين بكرة']);

        Event::create([
            'user_id' => $host->id,
            'title' => 'فات خلاص',
            'starts_at' => now()->subDay(),
            'privacy' => 'public',
        ]);
        Event::create([
            'user_id' => $host->id,
            'title' => 'سري',
            'starts_at' => now()->addDays(2),
            'privacy' => 'private',
        ]);

        $this->get(route('events.index'))
            ->assertOk()
            ->assertSee('قاعدين بكرة')
            ->assertDontSee('فات خلاص')
            ->assertDontSee('سري');
    }

    public function test_a_member_says_they_are_going_and_then_leaves(): void
    {
        $host = User::factory()->create(['username' => 'event_host_three']);
        $guest = User::factory()->create(['username' => 'event_guest']);
        $event = $this->makeEvent($host);

        $this->actingAs($guest)->post(route('events.join', $event), ['status' => 'going'])->assertRedirect();
        $this->assertSame('going', $event->statusFor($guest));

        $this->actingAs($guest)->post(route('events.leave', $event))->assertRedirect();
        $this->assertNull($event->fresh()->statusFor($guest));
    }

    public function test_interested_people_are_counted_apart(): void
    {
        $host = User::factory()->create(['username' => 'event_host_four']);
        $maybe = User::factory()->create(['username' => 'event_maybe']);
        $event = $this->makeEvent($host);

        $this->actingAs($maybe)->post(route('events.join', $event), ['status' => 'interested']);

        $this->assertSame(1, $event->going()->count());
        $this->assertSame(1, $event->interested()->count());
        $this->assertSame('interested', $event->statusFor($maybe));
    }

    public function test_a_private_event_is_hidden_from_everyone_else(): void
    {
        $host = User::factory()->create(['username' => 'event_host_five']);
        $other = User::factory()->create(['username' => 'event_other']);
        $event = $this->makeEvent($host, ['privacy' => 'private']);

        $this->actingAs($other)->get(route('events.show', $event))->assertNotFound();
        $this->actingAs($host)->get(route('events.show', $event))->assertOk();
    }

    public function test_only_the_host_can_delete_the_event(): void
    {
        $host = User::factory()->create(['username' => 'event_host_six']);
        $other = User::factory()->create(['username' => 'event_other_two']);
        $event = $this->makeEvent($host);

        $this->actingAs($other)->delete(route('events.destroy', $event))->assertForbidden();

        $this->actingAs($host)->delete(route('events.destroy', $event))->assertRedirect(route('events.index'));
        $this->assertNull(Event::find($event->id));
    }

    public function test_an_event_cannot_start_in_the_past(): void
    {
        $host = User::factory()->create(['username' => 'event_host_seven']);

        $this->actingAs($host)->post(route('events.store'), [
            'title' => 'فات',
            'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('starts_at');

        $this->assertSame(0, Event::count());
    }

    public function test_the_app_lists_events_and_answers_them(): void
    {
        $host = User::factory()->create(['username' => 'event_host_eight']);
        $guest = User::factory()->create(['username' => 'event_guest_two']);
        $event = $this->makeEvent($host, ['title' => 'تجمع وصال']);

        [, $plain] = ApiToken::issue($guest);
        $headers = ['Authorization' => 'Bearer '.$plain];

        $this->getJson('/api/v1/events', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.title', 'تجمع وصال')
            ->assertJsonPath('data.0.my_status', null);

        $this->postJson("/api/v1/events/{$event->id}/join", ['status' => 'going'], $headers)
            ->assertOk()
            ->assertJsonPath('data.my_status', 'going')
            ->assertJsonPath('data.going', 2);
    }

    public function test_the_host_hears_when_someone_says_they_are_coming(): void
    {
        $host = User::factory()->create(['username' => 'event_host_nine']);
        $guest = User::factory()->create(['username' => 'event_guest_three', 'name' => 'زائر']);
        $event = $this->makeEvent($host);

        $this->actingAs($guest)->post(route('events.join', $event), ['status' => 'going'])->assertRedirect();

        $this->assertSame(1, $host->fresh()->notifications()->count());
    }

    public function test_the_host_is_not_told_about_their_own_answer(): void
    {
        $host = User::factory()->create(['username' => 'event_host_ten']);
        $event = $this->makeEvent($host);

        $this->actingAs($host)->post(route('events.join', $event), ['status' => 'interested']);

        $this->assertSame(0, $host->fresh()->notifications()->count());
    }
}
