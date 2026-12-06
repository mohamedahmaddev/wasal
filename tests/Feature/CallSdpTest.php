<?php

namespace Tests\Feature;

use App\Events\CallSignal;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The two things that broke every call: SDP arriving trimmed, and a broadcast
 * payload too big for the socket to carry.
 */
class CallSdpTest extends TestCase
{
    use RefreshDatabase;

    private const SDP = "v=0\r\no=- 4611731400430051336 2 IN IP4 127.0.0.1\r\ns=-\r\nt=0 0\r\na=group:BUNDLE 0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\n";

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_offer_sdp_keeps_its_trailing_crlf(): void
    {
        $caller = User::factory()->create();
        $callee = User::factory()->create(['username' => 'callee_one']);

        $res = $this->withHeaders($this->headers($caller))
            ->postJson('/api/v1/calls', [
                'to' => $callee->username,
                'kind' => 'audio',
                'offer' => ['type' => 'offer', 'sdp' => self::SDP],
            ])
            ->assertCreated();

        $stored = $res->json('call.offer.sdp');
        $this->assertSame(self::SDP, $stored, 'The offer SDP must arrive byte for byte');
        $this->assertStringEndsWith("\r\n", $stored);
    }

    public function test_the_answer_sdp_keeps_its_trailing_crlf(): void
    {
        $caller = User::factory()->create();
        $callee = User::factory()->create(['username' => 'callee_two']);

        $call = $this->withHeaders($this->headers($caller))->postJson('/api/v1/calls', [
            'to' => $callee->username,
            'kind' => 'audio',
            'offer' => ['type' => 'offer', 'sdp' => self::SDP],
        ])->assertCreated()->json('call');

        $answer = str_replace('a=group:BUNDLE 0', 'a=group:BUNDLE 0'."\r\n".'a=msid-semantic: WMS', self::SDP);

        $res = $this->withHeaders($this->headers($callee))
            ->postJson('/api/v1/calls/'.$call['id'].'/answer', [
                'answer' => ['type' => 'answer', 'sdp' => $answer],
            ])
            ->assertOk();

        $this->assertSame($answer, $res->json('call.answer.sdp'));
    }

    public function test_the_answered_broadcast_leaves_the_offer_out_and_the_end_is_a_nudge(): void
    {
        Event::fake([CallSignal::class]);

        $caller = User::factory()->create();
        $callee = User::factory()->create(['username' => 'callee_three']);

        $call = $this->withHeaders($this->headers($caller))->postJson('/api/v1/calls', [
            'to' => $callee->username,
            'kind' => 'video',
            'offer' => ['type' => 'offer', 'sdp' => self::SDP],
        ])->assertCreated()->json('call');

        $this->withHeaders($this->headers($callee))
            ->postJson('/api/v1/calls/'.$call['id'].'/answer', [
                'answer' => ['type' => 'answer', 'sdp' => self::SDP],
            ])->assertOk();

        $this->withHeaders($this->headers($caller))
            ->postJson('/api/v1/calls/'.$call['id'].'/end')->assertOk();

        $events = Event::dispatched(CallSignal::class)->map(fn ($args) => $args[0]);

        $answered = $events->first(fn (CallSignal $e) => $e->type === 'answered');
        $this->assertNotNull($answered);
        $this->assertArrayNotHasKey('offer', $answered->payload['call']);
        $this->assertArrayHasKey('answer', $answered->payload['call']);

        $ended = $events->first(fn (CallSignal $e) => $e->type === 'ended');
        $this->assertNotNull($ended);
        $this->assertArrayNotHasKey('offer', $ended->payload['call']);
        $this->assertArrayNotHasKey('answer', $ended->payload['call']);
        $this->assertLessThan(1000, strlen(json_encode($ended->broadcastWith())));
    }
}
