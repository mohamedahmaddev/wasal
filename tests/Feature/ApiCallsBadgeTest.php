<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Call;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The phone app's half of the missed-call badge: read it from counts, clear it on the calls tab. */
class ApiCallsBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_carries_missed_calls_and_seen_resets_it(): void
    {
        $me = User::factory()->create();
        $caller = User::factory()->create(['name' => 'Someone Calling']);

        Call::create(['caller_id' => $caller->id, 'callee_id' => $me->id, 'kind' => 'video', 'status' => Call::STATUS_MISSED, 'offer' => []]);
        Call::create(['caller_id' => $caller->id, 'callee_id' => $me->id, 'kind' => 'audio', 'status' => Call::STATUS_MISSED, 'offer' => []]);

        [, $plain] = ApiToken::issue($me);
        $h = ['Authorization' => 'Bearer '.$plain];

        $this->getJson('/api/v1/counts', $h)->assertOk()->assertJsonPath('missed_calls', 2);
        $this->postJson('/api/v1/calls/seen', [], $h)->assertOk()->assertJsonPath('ok', true);
        $this->getJson('/api/v1/counts', $h)->assertOk()->assertJsonPath('missed_calls', 0);
    }

    public function test_someone_elses_missed_calls_do_not_show_on_mine(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $caller = User::factory()->create(['name' => 'Someone Calling']);

        Call::create(['caller_id' => $caller->id, 'callee_id' => $other->id, 'kind' => 'audio', 'status' => Call::STATUS_MISSED, 'offer' => []]);

        [, $plain] = ApiToken::issue($me);
        $this->getJson('/api/v1/counts', ['Authorization' => 'Bearer '.$plain])->assertOk()->assertJsonPath('missed_calls', 0);
    }
}
