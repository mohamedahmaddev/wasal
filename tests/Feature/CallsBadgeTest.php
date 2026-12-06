<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Call;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The little number on the calls tab: calls I missed and have not looked at yet. */
class CallsBadgeTest extends TestCase
{
    use RefreshDatabase;

    private function missed(User $from, User $to): Call
    {
        return Call::create([
            'caller_id' => $from->id,
            'callee_id' => $to->id,
            'kind' => 'audio',
            'status' => Call::STATUS_MISSED,
            'offer' => ['type' => 'offer', 'sdp' => 'v=0'],
        ]);
    }

    /** The text inside the calls tab's dot, or '' when there is no dot. */
    private function badge(string $html): string
    {
        if (! preg_match('/data-nav="calls\.index".*?<\/a>/s', $html, $m)) {
            return '';
        }

        return preg_match('/class="dot">([^<]*)</', $m[0], $d) ? trim($d[1]) : '';
    }

    public function test_the_calls_tab_shows_how_many_calls_i_missed(): void
    {
        $me = User::factory()->create();
        $caller = User::factory()->create(['name' => 'Someone Calling']);

        $this->missed($caller, $me);
        $this->missed($caller, $me);

        // A call I made and that ended is not something I missed.
        Call::create(['caller_id' => $me->id, 'callee_id' => $caller->id, 'kind' => 'audio', 'status' => Call::STATUS_ENDED, 'offer' => []]);

        $this->assertSame('2', $this->badge($this->actingAs($me)->get('/')->assertOk()->getContent()));
    }

    public function test_the_badge_stops_at_nine_plus(): void
    {
        $me = User::factory()->create();
        $caller = User::factory()->create(['name' => 'Persistent Caller']);

        for ($i = 0; $i < 11; $i++) {
            $this->missed($caller, $me);
        }

        $this->assertSame('9+', $this->badge($this->actingAs($me)->get('/')->getContent()));
    }

    public function test_opening_the_calls_page_clears_the_badge(): void
    {
        $me = User::factory()->create();
        $caller = User::factory()->create(['name' => 'Someone Calling']);
        $this->missed($caller, $me);

        $this->assertSame('1', $this->badge($this->actingAs($me)->get('/')->getContent()));

        $this->actingAs($me)->get('/calls')->assertOk();
        $this->assertNotNull($me->fresh()->calls_seen_at);

        $this->assertSame('', $this->badge($this->actingAs($me)->get('/')->getContent()));
    }

    public function test_a_call_missed_before_my_last_visit_is_not_counted(): void
    {
        $me = User::factory()->create(['calls_seen_at' => now()->subMinute()]);
        $caller = User::factory()->create(['name' => 'Old Caller']);

        $old = $this->missed($caller, $me);
        DB::table('calls')->where('id', $old->id)->update(['created_at' => now()->subHour()]);

        $this->missed($caller, $me);

        $this->assertSame('1', $this->badge($this->actingAs($me)->get('/')->getContent()));
    }

    public function test_the_app_gets_the_count_and_clears_it(): void
    {
        $me = User::factory()->create();
        $caller = User::factory()->create(['name' => 'Someone Calling']);
        $this->missed($caller, $me);

        [, $plain] = ApiToken::issue($me);
        $h = ['Authorization' => 'Bearer '.$plain];

        $this->getJson('/api/v1/counts', $h)->assertOk()->assertJsonPath('missed_calls', 1);

        $this->postJson('/api/v1/calls/seen', [], $h)->assertOk();
        $this->getJson('/api/v1/counts', $h)->assertOk()->assertJsonPath('missed_calls', 0);
    }
}
