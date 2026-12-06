<?php

namespace Tests\Feature;

use App\Models\Call;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CallsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_calls_page_lists_both_directions_with_the_right_words(): void
    {
        $caller = User::factory()->create(['name' => 'Mohamed Caller']);
        $callee = User::factory()->create(['name' => 'Ahmed Callee']);

        Call::create([
            'caller_id' => $caller->id,
            'callee_id' => $callee->id,
            'kind' => 'audio',
            'status' => Call::STATUS_MISSED,
            'offer' => ['type' => 'offer', 'sdp' => 'v=0'],
        ]);

        // The row's own call buttons carry the username, so this proves the call is listed
        // (the layout also prints other people's names in suggestions, which is not the list).
        $this->actingAs($caller)->get('/calls')
            ->assertOk()
            ->assertSee('data-call-to="'.$callee->username.'"', false)
            ->assertSee('محدش رد');

        $this->actingAs($callee)->get('/calls')
            ->assertOk()
            ->assertSee('data-call-to="'.$caller->username.'"', false)
            ->assertSee('مكالمة فايتة');
    }

    public function test_the_missed_tab_only_shows_calls_i_did_not_answer(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['name' => 'Other Person']);
        $third = User::factory()->create(['name' => 'Third Person']);

        // One I missed (they rang me, I never answered).
        Call::create(['caller_id' => $other->id, 'callee_id' => $me->id, 'kind' => 'video', 'status' => Call::STATUS_MISSED, 'offer' => []]);
        // One I rang and that was answered: not missed.
        Call::create(['caller_id' => $me->id, 'callee_id' => $third->id, 'kind' => 'audio', 'status' => Call::STATUS_ENDED, 'offer' => [], 'answered_at' => now()->subMinutes(3), 'ended_at' => now()->subMinutes(2)]);

        $this->actingAs($me)->get('/calls?filter=missed')
            ->assertOk()
            ->assertSee('data-call-to="'.$other->username.'"', false)
            ->assertDontSee('data-call-to="'.$third->username.'"', false);
    }

    public function test_a_stranger_cannot_see_a_call_they_are_not_part_of(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create(['name' => 'Between Them']);
        $stranger = User::factory()->create();

        Call::create(['caller_id' => $a->id, 'callee_id' => $b->id, 'kind' => 'audio', 'status' => Call::STATUS_ENDED, 'offer' => []]);

        $this->actingAs($stranger)->get('/calls')
            ->assertOk()
            ->assertDontSee('data-call-to="'.$b->username.'"', false)
            ->assertSee('مفيش مكالمات لسه');
    }
}
