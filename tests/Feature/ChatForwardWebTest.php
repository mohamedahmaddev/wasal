<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatForwardWebTest extends TestCase
{
    use RefreshDatabase;

    private function message(User $from, User $to, array $overrides = []): Message
    {
        return Message::create(array_merge([
            'sender_id' => $from->id,
            'receiver_id' => $to->id,
            'body' => 'الرابط ده مهم',
            'kind' => 'text',
        ], $overrides));
    }

    public function test_forwarding_from_the_chat_page_copies_the_text_and_keeps_the_link(): void
    {
        $sender = User::factory()->create(['name' => 'سارة', 'message_privacy' => 'everyone']);
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $friend = User::factory()->create(['message_privacy' => 'everyone']);

        $original = $this->message($sender, $me);

        $response = $this->actingAs($me)
            ->postJson('/chat/@'.$friend->username, ['forward_of' => $original->id])
            ->assertOk()
            ->assertJsonStructure(['html', 'id']);

        $copy = Message::findOrFail($response->json('id'));
        $this->assertSame('الرابط ده مهم', $copy->body);
        $this->assertSame($original->id, $copy->forwarded_from_id);
        $this->assertSame($friend->id, $copy->receiver_id);
        $this->assertStringContainsString('محوّلة من سارة', (string) $response->json('html'));
    }

    public function test_a_message_i_cannot_see_cannot_be_forwarded_from_the_web(): void
    {
        $a = User::factory()->create(['message_privacy' => 'everyone']);
        $b = User::factory()->create(['message_privacy' => 'everyone']);
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $friend = User::factory()->create(['message_privacy' => 'everyone']);

        $stranger = $this->message($a, $b);

        $this->actingAs($me)
            ->postJson('/chat/@'.$friend->username, ['forward_of' => $stranger->id])
            ->assertNotFound();
    }

    public function test_a_voice_note_cannot_be_forwarded_as_a_message(): void
    {
        $sender = User::factory()->create(['message_privacy' => 'everyone']);
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $friend = User::factory()->create(['message_privacy' => 'everyone']);

        $voice = $this->message($sender, $me, ['kind' => 'voice', 'body' => null, 'audio' => 'voice-notes/a.m4a']);

        $this->actingAs($me)
            ->postJson('/chat/@'.$friend->username, ['forward_of' => $voice->id])
            ->assertStatus(422);
    }

    public function test_the_forward_sheet_lists_my_conversations_with_where_to_post(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['name' => 'كريم', 'message_privacy' => 'everyone']);

        $this->message($partner, $me);

        $response = $this->actingAs($me)->getJson('/chat/forward-targets')->assertOk();

        $targets = $response->json('targets');
        $this->assertCount(1, $targets);
        $this->assertSame('كريم', $targets[0]['name']);
        $this->assertStringEndsWith('/chat/@'.$partner->username, $targets[0]['url']);
    }

    public function test_the_bubble_says_where_a_forwarded_message_came_from(): void
    {
        $sender = User::factory()->create(['name' => 'سارة', 'message_privacy' => 'everyone']);
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $friend = User::factory()->create(['message_privacy' => 'everyone']);

        $original = $this->message($sender, $me);
        $copy = $this->message($me, $friend, ['forwarded_from_id' => $original->id]);

        $html = view('partials.message', ['message' => $copy->fresh(), 'me' => $me])->render();

        $this->assertStringContainsString('محوّلة من سارة', $html);
        $this->assertStringContainsString('الرابط ده مهم', $html);
    }

    public function test_the_chat_page_has_the_forward_list_ready_before_it_is_asked_for(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);

        $this->message($partner, $me);

        $html = $this->actingAs($me)->get('/chat/@'.$partner->username)->assertOk()->getContent();

        // The list is fetched while the page is idle, so tapping forward never
        // waits on a request that sits behind the page's own polling.
        // The URL is JSON-escaped in the page, so match the path without slashes.
        // The address ships in the page's boot data; the wiring that uses it
        // lives in the chat module the page loads.
        $js = (string) file_get_contents(public_path('js/chat.js'));
        $this->assertStringContainsString('forward-targets', $html);
        $this->assertStringContainsString('loadForwardTargets', $js);
        $this->assertStringContainsString('setTimeout(loadForwardTargets', $js);
    }
}
