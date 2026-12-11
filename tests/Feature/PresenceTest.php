<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_visiting_a_page_marks_the_person_as_seen(): void
    {
        $me = User::factory()->create(['last_seen_at' => null]);

        $this->actingAs($me)->get('/')->assertOk();

        $this->assertNotNull($me->fresh()->last_seen_at);
        $this->assertTrue($me->fresh()->isOnline());
    }

    public function test_a_heartbeat_does_not_rewrite_a_fresh_timestamp(): void
    {
        $seen = now()->subSeconds(10);
        $me = User::factory()->create(['last_seen_at' => $seen]);

        $this->actingAs($me)->get('/')->assertOk();

        $this->assertSame(
            $seen->toDateTimeString(),
            $me->fresh()->last_seen_at->toDateTimeString()
        );
    }

    public function test_online_means_seen_in_the_last_five_minutes(): void
    {
        $recent = User::factory()->create(['last_seen_at' => now()->subMinutes(2)]);
        $old = User::factory()->create(['last_seen_at' => now()->subMinutes(30)]);
        $never = User::factory()->create(['last_seen_at' => null]);

        $this->assertTrue($recent->isOnline());
        $this->assertFalse($old->isOnline());
        $this->assertFalse($never->isOnline());
    }

    public function test_the_default_is_visible_to_anyone(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['last_seen_at' => now()]);

        $this->assertSame(__('متصل الآن'), $other->presenceLabel($me));
    }

    public function test_nobody_means_no_label_at_all(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['last_seen_at' => now(), 'presence_privacy' => 'nobody']);

        $this->assertNull($other->presenceLabel($me));
    }

    public function test_followers_only_hides_the_label_from_strangers(): void
    {
        $follower = User::factory()->create();
        $stranger = User::factory()->create();
        $other = User::factory()->create(['last_seen_at' => now(), 'presence_privacy' => 'followers']);
        $other->followers()->attach($follower->id);

        $this->assertSame(__('متصل الآن'), $other->presenceLabel($follower));
        $this->assertNull($other->presenceLabel($stranger));
    }

    public function test_a_block_hides_presence_both_ways(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['last_seen_at' => now()]);

        $me->blockedUsers()->attach($other->id);
        $this->assertNull($other->presenceLabel($me));

        $me->blockedUsers()->detach($other->id);
        $other->blockedUsers()->attach($me->id);
        $this->assertNull($other->presenceLabel($me));
    }

    public function test_you_get_no_label_about_yourself(): void
    {
        $me = User::factory()->create(['last_seen_at' => now()]);

        $this->assertNull($me->presenceLabel($me));
    }

    public function test_an_old_visit_shows_a_last_seen_line(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['last_seen_at' => now()->subHours(3)]);

        $label = $other->presenceLabel($me);

        $this->assertNotNull($label);
        $this->assertStringContainsString(__('آخر ظهور'), $label);
    }

    public function test_the_chat_page_shows_the_online_line(): void
    {
        $me = User::factory()->create();
        $partner = User::factory()->create(['last_seen_at' => now()]);

        $this->actingAs($me)->get('/chat/@'.$partner->username)
            ->assertOk()
            ->assertSee('id="presence"', false)
            ->assertSee(__('متصل الآن'));
    }

    public function test_the_chat_page_hides_the_line_when_presence_is_private(): void
    {
        $me = User::factory()->create();
        $partner = User::factory()->create(['last_seen_at' => now(), 'presence_privacy' => 'nobody']);

        $this->actingAs($me)->get('/chat/@'.$partner->username)
            ->assertOk()
            ->assertDontSee('id="presence"', false);
    }

    public function test_the_profile_form_saves_the_presence_setting(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->put('/profile', [
            'name' => $me->name,
            'username' => $me->username,
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
            'presence_privacy' => 'nobody',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('nobody', $me->fresh()->presence_privacy);
    }

    public function test_an_unknown_presence_value_is_rejected(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->put('/profile', [
            'name' => $me->name,
            'username' => $me->username,
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
            'presence_privacy' => 'sometimes',
        ])->assertSessionHasErrors('presence_privacy');
    }

    public function test_the_app_list_and_the_typing_hint_obey_presence_privacy(): void
    {
        $me = User::factory()->create();
        $shy = User::factory()->create(['presence_privacy' => 'nobody', 'last_seen_at' => now()]);
        $fan = User::factory()->create(['presence_privacy' => 'followers', 'last_seen_at' => now()]);

        [, $token] = \App\Models\ApiToken::issue($me);
        $h = ['Authorization' => 'Bearer '.$token];

        // A conversation has to exist for the list to carry them.
        \App\Models\Message::create(['sender_id' => $shy->id, 'receiver_id' => $me->id, 'body' => 'أهلاً']);
        \App\Models\Message::create(['sender_id' => $fan->id, 'receiver_id' => $me->id, 'body' => 'هاي']);

        $rows = collect($this->withHeaders($h)->getJson('/api/v1/chats')->assertOk()->json('data'))
            ->keyBy(fn ($r) => $r['partner']['username']);

        $this->assertFalse($rows[$shy->username]['partner']['online']);
        $this->assertNull($rows[$shy->username]['partner']['presence']);
        $this->assertFalse($rows[$fan->username]['partner']['online']);

        // Typing is presence: it stays hidden from the same audience.
        \Illuminate\Support\Facades\Cache::put('api-typing:'.$shy->id.':'.$me->id, 1, 12);
        $this->withHeaders($h)->getJson('/api/v1/chats/'.$shy->username.'/typing')
            ->assertOk()->assertJsonPath('typing', false);

        $me->following()->attach($fan->id);
        \Illuminate\Support\Facades\Cache::put('api-typing:'.$fan->id.':'.$me->id, 1, 12);
        $this->withHeaders($h)->getJson('/api/v1/chats/'.$fan->username.'/typing')
            ->assertOk()->assertJsonPath('typing', true);
    }

    public function test_the_chat_page_stops_the_typing_hint_when_presence_is_private(): void
    {
        $me = User::factory()->create(['presence_privacy' => 'nobody']);
        $partner = User::factory()->create(['last_seen_at' => now()]);

        $this->actingAs($me)->get('/chat/@'.$partner->username)->assertOk()
            ->assertSee('data-allow-out="0"', false)
            ->assertSee('data-allow-in="1"', false);

        $open = User::factory()->create(['presence_privacy' => 'everyone']);
        $this->actingAs($open)->get('/chat/@'.$partner->username)->assertOk()
            ->assertSee('data-allow-out="1"', false);
    }
}
