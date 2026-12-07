<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ChatPin;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatPinTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_pins_and_unpins_and_the_list_says_so(): void
    {
        $me = User::factory()->create();
        $you = User::factory()->create();
        Message::create(['sender_id' => $you->id, 'receiver_id' => $me->id, 'body' => 'hi']);
        $h = $this->headers($me);

        $this->withHeaders($h)->getJson('/api/v1/chats/'.$you->username.'/pin')->assertJsonPath('pinned', false);
        $this->withHeaders($h)->putJson('/api/v1/chats/'.$you->username.'/pin')->assertOk()->assertJsonPath('pinned', true);
        $this->withHeaders($h)->getJson('/api/v1/chats/'.$you->username.'/pin')->assertJsonPath('pinned', true);
        $this->withHeaders($h)->getJson('/api/v1/chats')->assertJsonPath('data.0.pinned', true);
        $this->assertSame(1, ChatPin::count());

        $this->withHeaders($h)->deleteJson('/api/v1/chats/'.$you->username.'/pin')->assertOk()->assertJsonPath('pinned', false);
        $this->assertSame(0, ChatPin::count());
    }

    public function test_a_pinned_conversation_stays_on_top_even_when_another_is_newer(): void
    {
        $me = User::factory()->create();
        $old = User::factory()->create();
        $fresh = User::factory()->create();

        Message::create(['sender_id' => $old->id, 'receiver_id' => $me->id, 'body' => 'قديمة'])->forceFill(['created_at' => now()->subDay()])->save();
        Message::create(['sender_id' => $fresh->id, 'receiver_id' => $me->id, 'body' => 'جديدة']);

        $this->withHeaders($this->headers($me))->getJson('/api/v1/chats')->assertJsonPath('data.0.partner.username', $fresh->username);

        $this->withHeaders($this->headers($me))->putJson('/api/v1/chats/'.$old->username.'/pin')->assertOk();

        $this->withHeaders($this->headers($me))->getJson('/api/v1/chats')
            ->assertJsonPath('data.0.partner.username', $old->username)
            ->assertJsonPath('data.0.pinned', true)
            ->assertJsonPath('data.1.pinned', false);

        // The website list uses the same order and shows the pin.
        $this->actingAs($me)->get(route('chat.index'))
            ->assertOk()
            ->assertSeeInOrder([$old->name, $fresh->name]);
    }

    public function test_the_website_toggle_and_page(): void
    {
        $me = User::factory()->create();
        $you = User::factory()->create();

        $this->actingAs($me)->putJson(route('chat.pin', $you))->assertOk();
        $this->assertTrue(ChatPin::has($me, $you));
        $this->actingAs($me)->get(route('chat.show', $you))->assertOk()->assertSee('pin-btn', false);
        $this->actingAs($me)->deleteJson(route('chat.unpin', $you))->assertOk();
        $this->assertFalse(ChatPin::has($me, $you));
    }
}
