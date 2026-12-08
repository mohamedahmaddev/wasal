<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatForwardTest extends TestCase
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

    public function test_a_message_can_be_passed_on_to_someone_else(): void
    {
        $sender = User::factory()->create(['name' => 'سارة']);
        $me = User::factory()->create();
        $friend = User::factory()->create();

        $original = $this->message($sender, $me);
        [, $token] = ApiToken::issue($me);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/chats/{$friend->username}/messages", ['forward_of' => $original->id])
            ->assertCreated()
            ->assertJsonPath('data.body', 'الرابط ده مهم')
            ->assertJsonPath('data.forwarded_from.sender', 'سارة');

        $copy = Message::findOrFail($response->json('data.id'));
        $this->assertSame($original->id, $copy->forwarded_from_id);
        $this->assertSame($me->id, $copy->sender_id);
        $this->assertSame($friend->id, $copy->receiver_id);
    }

    public function test_a_message_from_a_conversation_i_am_not_in_cannot_be_forwarded(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $me = User::factory()->create();
        $friend = User::factory()->create();

        $stranger = $this->message($a, $b);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/chats/{$friend->username}/messages", ['forward_of' => $stranger->id])
            ->assertNotFound();
    }

    public function test_only_text_is_forwarded_for_now(): void
    {
        $sender = User::factory()->create();
        $me = User::factory()->create();
        $friend = User::factory()->create();

        $voice = $this->message($sender, $me, ['kind' => 'voice', 'body' => null, 'audio' => 'chat/voice/x.m4a']);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/chats/{$friend->username}/messages", ['forward_of' => $voice->id])
            ->assertStatus(422);
    }

    public function test_an_ordinary_message_still_has_no_forward_marker(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/chats/{$friend->username}/messages", ['body' => 'عادي'])
            ->assertCreated()
            ->assertJsonPath('data.forwarded_from', null);
    }
}
