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

        $response = $this->get(route('events.index'))->assertOk()->assertSee('قاعدين بكرة');

        // Upcoming means upcoming: the event still ahead, and nothing else.
        $this->assertSame(
            ['قاعدين بكرة'],
            collect($response->viewData('mine'))
                ->merge($response->viewData('events')->items())
                ->pluck('title')->all(),
        );

        // A past event has its own section now; a private one appears nowhere.
        $this->assertSame(['فات خلاص'], collect($response->viewData('past'))->pluck('title')->all());
        $response->assertDontSee('سري');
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

    public function test_the_host_invites_a_follower_and_they_hear_about_it(): void
    {
        $host = User::factory()->create(['username' => 'invite_host']);
        $friend = User::factory()->create(['username' => 'invite_friend', 'name' => 'صاحب مدعو']);
        $friend->following()->attach($host->id);
        $event = $this->makeEvent($host);

        $this->actingAs($host)->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('ادعي أصحابك')
            ->assertSee('صاحب مدعو');

        $this->actingAs($host)
            ->post(route('events.invite', $event), ['user_id' => $friend->id])
            ->assertRedirect();

        $this->assertDatabaseHas('event_invites', [
            'event_id' => $event->id,
            'inviter_id' => $host->id,
            'invited_id' => $friend->id,
        ]);
        $this->assertSame(1, $friend->fresh()->notifications()->count());
    }

    public function test_the_same_friend_is_not_invited_twice(): void
    {
        $host = User::factory()->create(['username' => 'invite_host_two']);
        $friend = User::factory()->create(['username' => 'invite_friend_two']);
        $friend->following()->attach($host->id);
        $event = $this->makeEvent($host);

        $this->actingAs($host)->post(route('events.invite', $event), ['user_id' => $friend->id]);
        $this->actingAs($host)->post(route('events.invite', $event), ['user_id' => $friend->id]);

        $this->assertSame(1, $event->invites()->count());
        $this->assertSame(1, $friend->fresh()->notifications()->count());
    }

    public function test_someone_who_is_not_coming_cannot_invite_people(): void
    {
        $host = User::factory()->create(['username' => 'invite_host_three']);
        $stranger = User::factory()->create(['username' => 'invite_stranger']);
        $friend = User::factory()->create(['username' => 'invite_friend_three']);
        $event = $this->makeEvent($host);

        $this->actingAs($stranger)
            ->post(route('events.invite', $event), ['user_id' => $friend->id])
            ->assertForbidden();
    }

    public function test_a_friend_who_already_answered_is_not_invited(): void
    {
        $host = User::factory()->create(['username' => 'invite_host_four']);
        $friend = User::factory()->create(['username' => 'invite_friend_four']);
        $event = $this->makeEvent($host);
        $this->actingAs($friend)->post(route('events.join', $event), ['status' => 'going']);

        $this->actingAs($host)
            ->post(route('events.invite', $event), ['user_id' => $friend->id])
            ->assertStatus(422);
    }

    public function test_the_app_creates_an_event_and_the_host_is_coming(): void
    {
        $host = User::factory()->create(['username' => 'app_event_host']);
        [, $plain] = ApiToken::issue($host);
        $headers = ['Authorization' => 'Bearer '.$plain];

        $response = $this->postJson('/api/v1/events', [
            'title' => 'مناسبة من التطبيق',
            'description' => 'تفاصيل',
            'place' => 'الزقازيق',
            'starts_at' => now()->addDays(5)->toIso8601String(),
        ], $headers)->assertCreated();

        $response->assertJsonPath('data.title', 'مناسبة من التطبيق')
            ->assertJsonPath('data.my_status', 'going')
            ->assertJsonPath('data.going', 1);

        $event = Event::latest('id')->firstOrFail();
        $this->assertTrue($event->isHostedBy($host));
        $this->assertSame('public', $event->privacy);
    }

    public function test_the_app_will_not_take_an_event_in_the_past(): void
    {
        $host = User::factory()->create(['username' => 'app_event_host_two']);
        [, $plain] = ApiToken::issue($host);

        $this->postJson('/api/v1/events', [
            'title' => 'فاتت',
            'starts_at' => now()->subDay()->toIso8601String(),
        ], ['Authorization' => 'Bearer '.$plain])->assertStatus(422);
    }

    public function test_only_the_host_deletes_the_event_from_the_app(): void
    {
        $host = User::factory()->create(['username' => 'app_event_host_three']);
        $guest = User::factory()->create(['username' => 'app_event_guest_three']);
        $event = $this->makeEvent($host);

        [, $guestPlain] = ApiToken::issue($guest);
        $this->deleteJson("/api/v1/events/{$event->id}", [], ['Authorization' => 'Bearer '.$guestPlain])
            ->assertForbidden();

        [, $hostPlain] = ApiToken::issue($host);
        $this->deleteJson("/api/v1/events/{$event->id}", [], ['Authorization' => 'Bearer '.$hostPlain])
            ->assertOk();

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
    }

    public function test_the_app_shows_who_is_coming(): void
    {
        $host = User::factory()->create(['username' => 'app_event_host_four']);
        $guest = User::factory()->create(['username' => 'app_event_guest_four', 'name' => 'واحد جاي']);
        $event = $this->makeEvent($host);
        $this->actingAs($guest)->post(route('events.join', $event), ['status' => 'going']);

        [, $plain] = ApiToken::issue($guest);
        $response = $this->getJson("/api/v1/events/{$event->id}", ['Authorization' => 'Bearer '.$plain])
            ->assertOk();

        $names = collect($response->json('data.people'))->pluck('name');
        $this->assertContains('واحد جاي', $names);
        $this->assertContains($host->name, $names);
    }
}
