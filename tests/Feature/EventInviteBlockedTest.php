<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The event page offers "invite these friends" one tap away. Someone I blocked
 * must not be in that list: the invitation itself refuses them, so the name is
 * only a dead end that reminds me of them.
 */
class EventInviteBlockedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_blocked_person_is_not_offered_as_an_invite(): void
    {
        $host = User::factory()->create(['username' => 'event_host_block']);
        $friend = User::factory()->create(['name' => 'صديق مقبول', 'username' => 'friend_ok']);
        $blocked = User::factory()->create(['name' => 'شخص محظور', 'username' => 'blocked_one']);

        $host->followers()->attach($friend->id);
        $host->followers()->attach($blocked->id);
        $host->blockedUsers()->attach($blocked->id);

        $event = Event::create([
            'user_id' => $host->id,
            'title' => 'قعدة',
            'starts_at' => now()->addDays(3),
            'privacy' => 'public',
        ]);

        $this->actingAs($host)->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('صديق مقبول')
            ->assertDontSee('شخص محظور');
    }
}
