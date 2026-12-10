<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One conversation's photos and videos on a page of their own, so a picture
 * from weeks ago does not have to be found by scrolling back through the chat.
 */
class ChatMediaTest extends TestCase
{
    use RefreshDatabase;

    private function photo(User $from, User $to, string $url = 'https://example.test/photo.jpg'): Message
    {
        return Message::create([
            'sender_id' => $from->id,
            'receiver_id' => $to->id,
            'body' => null,
            'image' => $url,
            'kind' => 'text',
        ]);
    }

    private function video(User $from, User $to, string $url = 'https://example.test/clip.mp4'): Message
    {
        return Message::create([
            'sender_id' => $from->id,
            'receiver_id' => $to->id,
            'body' => null,
            'video' => $url,
            'kind' => 'video',
        ]);
    }

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_page_lists_the_photos_of_this_conversation_only(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);
        $stranger = User::factory()->create(['message_privacy' => 'everyone']);

        $this->photo($partner, $me, 'https://example.test/from-her.jpg');
        $this->video($me, $partner, 'https://example.test/from-me.mp4');
        Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'كلام عادي']);
        $this->photo($stranger, $me, 'https://example.test/other-chat.jpg');

        $this->actingAs($me)->get('/chat/@'.$partner->username.'/media')
            ->assertOk()
            ->assertSee('from-her.jpg', false)
            ->assertSee('from-me.mp4', false)
            ->assertDontSee('other-chat.jpg', false)
            // A text-only message has nothing to show in a media grid.
            ->assertDontSee('كلام عادي', false);
    }

    public function test_a_deleted_photo_is_not_in_the_grid(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);

        $gone = $this->photo($partner, $me, 'https://example.test/gone.jpg');
        $gone->forceFill(['deleted_at' => now()])->save();
        $this->photo($partner, $me, 'https://example.test/kept.jpg');

        $this->actingAs($me)->get('/chat/@'.$partner->username.'/media')
            ->assertOk()
            ->assertSee('kept.jpg', false)
            ->assertDontSee('gone.jpg', false);
    }

    public function test_an_empty_conversation_says_so(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);

        $this->actingAs($me)->get('/chat/@'.$partner->username.'/media')
            ->assertOk()
            ->assertSee('مفيش صور ولا فيديو', false);
    }

    public function test_a_stranger_cannot_read_a_conversation_s_media(): void
    {
        $me = User::factory()->create(['message_privacy' => 'nobody']);
        $stranger = User::factory()->create(['message_privacy' => 'nobody']);

        $this->actingAs($me)->get('/chat/@'.$stranger->username.'/media')->assertForbidden();
    }

    public function test_the_chat_page_links_to_the_media_page(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);
        Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'أهلا']);

        $this->actingAs($me)->get(route('chat.show', $partner))
            ->assertOk()
            ->assertSee(route('chat.media', $partner), false);
    }

    public function test_the_app_gets_the_same_grid_newest_first(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);

        $old = $this->photo($partner, $me, 'https://example.test/old.jpg');
        $new = $this->video($me, $partner, 'https://example.test/new.mp4');

        $res = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/chats/'.$partner->username.'/media')
            ->assertOk();

        $rows = $res->json('data');
        $this->assertCount(2, $rows);
        $this->assertSame($new->id, $rows[0]['id']);
        $this->assertSame('video', $rows[0]['kind']);
        $this->assertTrue($rows[0]['mine']);
        $this->assertSame($old->id, $rows[1]['id']);
        $this->assertSame('image', $rows[1]['kind']);
        $this->assertFalse($res->json('more'));
    }

    public function test_the_app_media_grid_needs_a_conversation(): void
    {
        $me = User::factory()->create(['message_privacy' => 'nobody']);
        $stranger = User::factory()->create(['message_privacy' => 'nobody']);

        $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/chats/'.$stranger->username.'/media')
            ->assertForbidden();
    }
}
