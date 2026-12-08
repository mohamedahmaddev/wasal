<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A photo someone sent me is worth passing on, and the copy has to carry the
 * picture itself: a forwarded bubble with no image in it says nothing.
 */
class ChatForwardPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const PHOTO = 'https://wasal.alwaysdata.net/media/photo-123.jpg';

    private function photo(User $from, User $to, array $overrides = []): Message
    {
        return Message::create(array_merge([
            'sender_id' => $from->id,
            'receiver_id' => $to->id,
            'body' => null,
            'image' => self::PHOTO,
            'kind' => 'text',
        ], $overrides));
    }

    public function test_a_photo_can_be_forwarded_from_the_api(): void
    {
        $sender = User::factory()->create(['name' => 'سارة']);
        $me = User::factory()->create();
        $friend = User::factory()->create();

        $original = $this->photo($sender, $me);
        [, $token] = ApiToken::issue($me);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/chats/{$friend->username}/messages", ['forward_of' => $original->id])
            ->assertCreated()
            ->assertJsonPath('data.forwarded_from.sender', 'سارة');

        $copy = Message::findOrFail($response->json('data.id'));
        $this->assertSame(self::PHOTO, $copy->image);
        $this->assertSame($original->id, $copy->forwarded_from_id);
        $this->assertSame($friend->id, $copy->receiver_id);
    }

    public function test_a_photo_can_be_forwarded_from_the_chat_page(): void
    {
        $sender = User::factory()->create(['name' => 'سارة', 'message_privacy' => 'everyone']);
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $friend = User::factory()->create(['message_privacy' => 'everyone']);

        $original = $this->photo($sender, $me);

        $response = $this->actingAs($me)
            ->postJson('/chat/@'.$friend->username, ['forward_of' => $original->id])
            ->assertOk()
            ->assertJsonStructure(['html', 'id']);

        $copy = Message::findOrFail($response->json('id'));
        $this->assertSame(self::PHOTO, $copy->image);
        $this->assertStringContainsString('محوّلة من سارة', (string) $response->json('html'));
        $this->assertStringContainsString(self::PHOTO, (string) $response->json('html'));
    }

    public function test_a_voice_note_still_cannot_be_forwarded(): void
    {
        $sender = User::factory()->create();
        $me = User::factory()->create();
        $friend = User::factory()->create();

        $voice = Message::create([
            'sender_id' => $sender->id,
            'receiver_id' => $me->id,
            'body' => null,
            'kind' => 'voice',
            'audio' => 'https://wasal.alwaysdata.net/media/note-1.m4a',
        ]);

        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/chats/{$friend->username}/messages", ['forward_of' => $voice->id])
            ->assertStatus(422);
    }
}
