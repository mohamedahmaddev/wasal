<?php

namespace Tests\Feature;

use App\Events\CallSignal;
use App\Models\ApiToken;
use App\Models\Call;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CallTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_a_call_rings_the_other_person_and_is_kept_while_it_rings(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $res = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', [
                'to' => $callee->username,
                'kind' => 'audio',
                'offer' => ['type' => 'offer', 'sdp' => 'v=0'],
            ])
            ->assertCreated()
            ->assertJsonPath('call.status', Call::STATUS_RINGING)
            ->assertJsonPath('call.kind', 'audio');

        $id = $res->json('call.id');
        $this->assertSame('v=0', Call::find($id)->offer['sdp']);

        Event::assertDispatched(CallSignal::class, fn (CallSignal $e) => $e->toUserId === $callee->id && $e->type === 'incoming');
    }

    public function test_the_callee_sees_a_ringing_call_after_reconnecting(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'video', 'offer' => ['type' => 'offer']])
            ->assertCreated();

        $this->withHeaders($this->bearer($callee))
            ->getJson('/api/v1/calls/pending')
            ->assertOk()
            ->assertJsonCount(1, 'calls')
            ->assertJsonPath('calls.0.kind', 'video');

        $this->withHeaders($this->bearer($caller))
            ->getJson('/api/v1/calls/pending')
            ->assertOk()
            ->assertJsonCount(0, 'calls');
    }

    public function test_answering_hands_the_answer_back_to_the_caller(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->json('call.id');

        $this->withHeaders($this->bearer($callee))
            ->postJson("/api/v1/calls/{$id}/answer", ['answer' => ['type' => 'answer', 'sdp' => 'v=1']])
            ->assertOk()
            ->assertJsonPath('call.status', Call::STATUS_ACCEPTED);

        $call = Call::find($id);
        $this->assertSame('v=1', $call->answer['sdp']);
        $this->assertNotNull($call->answered_at);

        Event::assertDispatched(CallSignal::class, fn (CallSignal $e) => $e->toUserId === $caller->id && $e->type === 'answered');
    }

    public function test_ice_candidates_reach_the_other_side_only(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->json('call.id');

        $this->withHeaders($this->bearer($callee))->postJson("/api/v1/calls/{$id}/answer", ['answer' => ['type' => 'answer']])->assertOk();

        $this->withHeaders($this->bearer($caller))
            ->postJson("/api/v1/calls/{$id}/ice", ['candidate' => ['candidate' => 'candidate:1 1 udp 1 1.2.3.4 5000 typ host']])
            ->assertOk();

        Event::assertDispatched(CallSignal::class, fn (CallSignal $e) => $e->toUserId === $callee->id && $e->type === 'ice');
    }

    public function test_someone_else_cannot_touch_the_call(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $outsider = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->json('call.id');

        $this->withHeaders($this->bearer($outsider))->getJson("/api/v1/calls/{$id}")->assertForbidden();
        $this->withHeaders($this->bearer($outsider))->postJson("/api/v1/calls/{$id}/answer", ['answer' => []])->assertForbidden();
        $this->withHeaders($this->bearer($outsider))->postJson("/api/v1/calls/{$id}/end")->assertForbidden();
    }

    public function test_declining_and_hanging_up_while_ringing_are_recorded(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $declined = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->json('call.id');

        $this->withHeaders($this->bearer($callee))
            ->postJson("/api/v1/calls/{$declined}/decline")
            ->assertOk()
            ->assertJsonPath('call.status', Call::STATUS_DECLINED);

        $missed = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->json('call.id');

        $this->withHeaders($this->bearer($caller))
            ->postJson("/api/v1/calls/{$missed}/end")
            ->assertOk()
            ->assertJsonPath('call.status', Call::STATUS_MISSED);

        $this->assertNotNull(Call::find($missed)->ended_at);
    }

    public function test_a_blocked_person_cannot_call_and_nobody_calls_themselves(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $callee->blockedUsers()->attach($caller->id);

        $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->assertForbidden();

        $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $caller->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->assertStatus(422);
    }

    public function test_the_ice_server_list_carries_the_configured_turn_relay(): void
    {
        // The relay is configuration, not a hardcoded provider: the old default
        // pointed at a service that no longer exists, so the test now supplies
        // one and checks it comes through with its credentials.
        config([
            'services.ice.turn_urls' => 'turn:relay.example:3478',
            'services.ice.turn_username' => 'relay-user',
            'services.ice.turn_credential' => 'relay-pass',
        ]);

        $user = User::factory()->create();

        $res = $this->withHeaders($this->bearer($user))->getJson('/api/v1/calls/ice')->assertOk();

        $servers = $res->json('ice_servers');
        $this->assertNotEmpty($servers);
        $turn = collect($servers)->first(fn ($s) => str_starts_with((string) ($s['urls'][0] ?? ''), 'turn:'));
        $this->assertNotNull($turn);
        $this->assertNotEmpty($turn['credential']);
    }

    public function test_the_website_routes_work_with_a_session(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $id = $this->actingAs($caller)
            ->postJson('/calls', ['to' => $callee->username, 'kind' => 'video', 'offer' => ['type' => 'offer']])
            ->assertCreated()
            ->json('call.id');

        $this->actingAs($callee)->postJson("/calls/{$id}/answer", ['answer' => ['type' => 'answer']])->assertOk();
        $this->actingAs($caller)->getJson('/calls/ice')->assertOk()->assertJsonStructure(['ice_servers']);
    }

    public function test_a_client_that_missed_the_socket_can_still_collect_candidates(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer']])
            ->json('call.id');

        $this->withHeaders($this->bearer($callee))->postJson("/api/v1/calls/{$id}/answer", ['answer' => ['type' => 'answer']])->assertOk();

        $this->withHeaders($this->bearer($caller))
            ->postJson("/api/v1/calls/{$id}/ice", ['candidate' => ['candidate' => 'candidate:1 1 udp 1 192.0.2.1 5000 typ host']])
            ->assertOk();

        $mine = $this->withHeaders($this->bearer($caller))->getJson("/api/v1/calls/{$id}/ice")->assertOk();
        $mine->assertJsonCount(0, 'candidates');          // never my own

        $theirs = $this->withHeaders($this->bearer($callee))->getJson("/api/v1/calls/{$id}/ice")->assertOk();
        $theirs->assertJsonCount(1, 'candidates');
        $this->assertStringContainsString('192.0.2.1', $theirs->json('candidates.0.candidate.candidate'));

        $last = $theirs->json('candidates.0.id');
        $this->withHeaders($this->bearer($callee))->getJson("/api/v1/calls/{$id}/ice?after={$last}")
            ->assertOk()->assertJsonCount(0, 'candidates');
    }

    public function test_the_api_lists_my_call_history_with_both_directions(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $third = User::factory()->create();

        Call::create([
            'caller_id' => $me->id, 'callee_id' => $other->id, 'kind' => 'audio',
            'status' => Call::STATUS_ENDED, 'offer' => [],
            'answered_at' => now()->subMinutes(5), 'ended_at' => now()->subMinutes(2),
        ]);
        Call::create([
            'caller_id' => $other->id, 'callee_id' => $me->id, 'kind' => 'video',
            'status' => Call::STATUS_MISSED, 'offer' => [],
        ]);
        // Somebody else's call must never appear.
        Call::create([
            'caller_id' => $other->id, 'callee_id' => $third->id, 'kind' => 'audio',
            'status' => Call::STATUS_ENDED, 'offer' => [],
        ]);

        $this->withHeaders($this->bearer($me))->getJson('/api/v1/calls')
            ->assertOk()
            ->assertJsonCount(2, 'calls')
            ->assertJsonPath('calls.0.status', 'missed')
            ->assertJsonPath('calls.0.outgoing', false)
            ->assertJsonPath('calls.0.kind', 'video')
            ->assertJsonPath('calls.1.outgoing', true)
            ->assertJsonPath('calls.1.seconds', 180)
            ->assertJsonPath('calls.1.other.username', $other->username);

        $this->withHeaders($this->bearer($me))->getJson('/api/v1/calls?filter=missed')
            ->assertOk()
            ->assertJsonCount(1, 'calls')
            ->assertJsonPath('calls.0.status', 'missed');
    }

    public function test_a_missed_call_lands_in_the_callee_alerts(): void
    {
        Event::fake([CallSignal::class]);
        $caller = User::factory()->create(['name' => 'محمد']);
        $callee = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']])
            ->json('call.id');

        // The caller gives up while it is still ringing.
        $this->withHeaders($this->bearer($caller))->postJson("/api/v1/calls/{$id}/end")->assertOk();

        $callee->refresh();
        $this->assertSame(Call::STATUS_MISSED, Call::find($id)->status);
        $this->assertSame(1, $callee->unreadNotifications()->count());
        $this->assertStringContainsString('محمد', (string) $callee->notifications()->first()->data['message']);
    }

    public function test_ringing_someone_who_is_already_in_a_call_says_busy(): void
    {
        Event::fake([CallSignal::class]);
        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $third = User::factory()->create();

        // Callee is on a call with somebody else right now.
        Call::create([
            'caller_id' => $callee->id, 'callee_id' => $third->id, 'kind' => 'audio',
            'status' => Call::STATUS_ACCEPTED, 'offer' => [], 'answer' => [], 'answered_at' => now(),
        ]);

        $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']])
            ->assertStatus(409);

        // The call they were on is untouched.
        $this->assertSame(1, Call::where('status', Call::STATUS_ACCEPTED)->count());
    }

    public function test_a_person_already_on_a_call_cannot_start_another(): void
    {
        Event::fake([CallSignal::class]);
        $caller = User::factory()->create();
        $callee = User::factory()->create();
        $third = User::factory()->create();

        Call::create([
            'caller_id' => $third->id, 'callee_id' => $caller->id, 'kind' => 'video',
            'status' => Call::STATUS_ACCEPTED, 'offer' => [], 'answer' => [], 'answered_at' => now(),
        ]);

        $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']])
            ->assertStatus(409);
    }

    public function test_a_call_obeys_who_may_message_me(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create(['message_privacy' => 'followers']);

        $payload = ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']];

        // A stranger cannot ring a person who keeps messages to followers.
        $this->withHeaders($this->bearer($caller))->postJson('/api/v1/calls', $payload)->assertStatus(403);
        $this->assertSame(0, Call::count());

        // A follower can.
        $caller->following()->attach($callee->id);
        $this->withHeaders($this->bearer($caller))->postJson('/api/v1/calls', $payload)->assertCreated();

        // "Off" shuts the door for everyone.
        $callee->update(['message_privacy' => 'off']);
        $other = User::factory()->create();
        $other->following()->attach($callee->id);
        $this->withHeaders($this->bearer($other))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']])
            ->assertStatus(403);
    }

    public function test_a_call_line_never_lands_in_a_blocked_chat(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']])
            ->json('call.id');

        // They block each other while it is still ringing, then the ring dies.
        $callee->blockedUsers()->attach($caller->id);
        $this->withHeaders($this->bearer($caller))->postJson("/api/v1/calls/{$id}/end")->assertOk();

        $this->assertSame(Call::STATUS_MISSED, Call::find($id)->status);
        // No "missed call" line, no alert: a blocked person stays out of the chat.
        $this->assertSame(0, Message::count());
        $this->assertSame(0, $callee->fresh()->unreadNotifications()->count());
    }

    public function test_hanging_up_an_answered_call_is_not_recorded_as_a_decline(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create();

        $id = $this->withHeaders($this->bearer($caller))
            ->postJson('/api/v1/calls', ['to' => $callee->username, 'kind' => 'audio', 'offer' => ['type' => 'offer', 'sdp' => 'v=0']])
            ->json('call.id');

        $this->withHeaders($this->bearer($callee))
            ->postJson("/api/v1/calls/{$id}/answer", ['answer' => ['type' => 'answer', 'sdp' => 'v=0']])
            ->assertOk();

        // The callee presses the red button after answering: that is a hang-up.
        $this->withHeaders($this->bearer($callee))->postJson("/api/v1/calls/{$id}/decline")->assertOk();

        $call = Call::find($id);
        $this->assertSame(Call::STATUS_ENDED, $call->status);
        $this->assertNotNull($call->answered_at);
        $this->assertNotNull($call->ended_at);
    }
}
