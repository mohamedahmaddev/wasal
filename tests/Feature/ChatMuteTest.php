<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ChatMute;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatMuteTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_mutes_and_unmutes_and_the_list_says_so(): void
    {
        $me = User::factory()->create();
        $you = User::factory()->create();
        Message::create(['sender_id' => $you->id, 'receiver_id' => $me->id, 'body' => 'hi']);
        $h = $this->headers($me);

        $this->withHeaders($h)->getJson('/api/v1/chats/'.$you->username.'/mute')->assertJsonPath('muted', false);
        $this->withHeaders($h)->putJson('/api/v1/chats/'.$you->username.'/mute')->assertOk()->assertJsonPath('muted', true);
        $this->withHeaders($h)->getJson('/api/v1/chats/'.$you->username.'/mute')->assertJsonPath('muted', true);
        $this->withHeaders($h)->getJson('/api/v1/chats')->assertJsonPath('data.0.muted', true);
        $this->assertSame(1, ChatMute::count());

        $this->withHeaders($h)->deleteJson('/api/v1/chats/'.$you->username.'/mute')->assertOk()->assertJsonPath('muted', false);
        $this->assertSame(0, ChatMute::count());
    }

    public function test_a_muted_chat_makes_no_bell_entry_and_no_badge(): void
    {
        $me = User::factory()->create();
        $you = User::factory()->create();
        ChatMute::create(['user_id' => $me->id, 'muted_user_id' => $you->id]);

        $this->withHeaders($this->headers($you))
            ->postJson('/api/v1/chats/'.$me->username.'/messages', ['body' => 'مرحبا'])->assertCreated();

        $this->assertSame(0, $me->unreadNotifications()->count());
        $this->assertSame(0, app(\App\Repositories\Contracts\MessageRepositoryInterface::class)->unreadCountFor($me));
        $this->assertSame(1, Message::where('receiver_id', $me->id)->whereNull('read_at')->count());
    }

    public function test_an_unmuted_chat_still_notifies(): void
    {
        $me = User::factory()->create();
        $you = User::factory()->create();

        $this->withHeaders($this->headers($you))
            ->postJson('/api/v1/chats/'.$me->username.'/messages', ['body' => 'مرحبا'])->assertCreated();

        $this->assertSame(1, $me->unreadNotifications()->count());
    }

    public function test_the_website_toggle_and_page(): void
    {
        $me = User::factory()->create();
        $you = User::factory()->create();

        $this->actingAs($me)->putJson(route('chat.mute', $you))->assertOk();
        $this->assertTrue(ChatMute::has($me, $you));
        $this->actingAs($me)->get(route('chat.show', $you))->assertOk()->assertSee('mute-btn', false);
        $this->actingAs($me)->deleteJson(route('chat.unmute', $you))->assertOk();
        $this->assertFalse(ChatMute::has($me, $you));
    }
}
