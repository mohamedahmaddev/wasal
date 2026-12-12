<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatSendTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User} */
    private function pair(): array
    {
        return [
            User::factory()->create(['message_privacy' => 'everyone']),
            User::factory()->create(['message_privacy' => 'everyone']),
        ];
    }

    public function test_sending_without_javascript_still_redirects(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)
            ->post('/chat/@'.$partner->username, ['body' => 'مرحبا'])
            ->assertRedirect();

        $this->assertSame(1, Message::count());
    }

    public function test_a_background_send_answers_with_the_message_markup(): void
    {
        [$me, $partner] = $this->pair();

        $response = $this->actingAs($me)
            ->postJson('/chat/@'.$partner->username, ['body' => 'مرحبا يا صاحبي'])
            ->assertOk()
            ->assertJsonStructure(['html', 'id']);

        $this->assertStringContainsString('مرحبا يا صاحبي', (string) $response->json('html'));
        $this->assertSame(Message::first()->id, $response->json('id'));
    }

    public function test_consecutive_messages_are_not_rejected_by_a_chat_specific_limit(): void
    {
        [$me, $partner] = $this->pair();
        $this->actingAs($me);

        for ($i = 0; $i < 32; $i++) {
            $this->postJson(route('chat.store', $partner), ['body' => 'Message '.$i])->assertOk();
        }
        $this->assertSame(32, Message::count());
    }

    public function test_the_app_can_also_send_more_than_thirty_messages_in_a_minute(): void
    {
        [$me, $partner] = $this->pair();
        [, $token] = \App\Models\ApiToken::issue($me);
        $this->withToken($token);

        for ($i = 0; $i < 32; $i++) {
            $this->postJson('/api/v1/chats/'.$partner->username.'/messages', ['body' => 'Message '.$i])->assertCreated();
        }
        $this->assertSame(32, Message::count());
    }

    public function test_a_double_submit_is_stored_once(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)->postJson('/chat/@'.$partner->username, ['body' => 'مرة واحدة']);
        $this->actingAs($me)->postJson('/chat/@'.$partner->username, ['body' => 'مرة واحدة']);

        $this->assertSame(1, Message::count());
    }

    public function test_an_empty_box_sends_a_like(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)
            ->postJson('/chat/@'.$partner->username, ['kind' => 'like'])
            ->assertOk();

        $message = Message::first();
        $this->assertSame('like', $message->kind);
        $this->assertNull($message->body);
    }

    public function test_a_like_is_not_repeated_by_a_double_tap(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)->postJson('/chat/@'.$partner->username, ['kind' => 'like']);
        $this->actingAs($me)->postJson('/chat/@'.$partner->username, ['kind' => 'like']);

        $this->assertSame(1, Message::count());
    }

    public function test_a_completely_empty_message_is_rejected(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)
            ->postJson('/chat/@'.$partner->username, ['body' => '   '])
            ->assertStatus(422);
    }

    public function test_the_same_text_after_a_while_is_a_new_message(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)->postJson('/chat/@'.$partner->username, ['body' => 'تمام']);
        $this->travel(10)->seconds();
        $this->actingAs($me)->postJson('/chat/@'.$partner->username, ['body' => 'تمام']);

        $this->assertSame(2, Message::count());
    }

    public function test_a_voice_note_is_stored_and_rendered(): void
    {
        [$me, $partner] = $this->pair();

        \Illuminate\Support\Facades\Storage::fake('public');

        $file = \Illuminate\Http\UploadedFile::fake()->create('voice.webm', 40, 'audio/webm');

        $response = $this->actingAs($me)
            ->postJson('/chat/@'.$partner->username, ['kind' => 'voice', 'audio' => $file])
            ->assertOk();

        $message = Message::first();
        $this->assertSame('voice', $message->kind);
        $this->assertNull($message->body);
        $this->assertNotNull($message->audio);
        $this->assertStringContainsString('<audio', (string) $response->json('html'));
    }

    public function test_a_voice_note_without_a_file_is_rejected(): void
    {
        [$me, $partner] = $this->pair();

        $this->actingAs($me)
            ->postJson('/chat/@'.$partner->username, ['kind' => 'voice'])
            ->assertStatus(422);
    }

    public function test_a_voice_comment_is_stored_and_rendered(): void
    {
        $user = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $user->id, 'body' => 'بوست']);

        \Illuminate\Support\Facades\Storage::fake('public');

        $file = \Illuminate\Http\UploadedFile::fake()->create('voice.webm', 30, 'audio/webm');

        $response = $this->actingAs($user)
            ->postJson('/posts/'.$post->id.'/comments', ['audio' => $file])
            ->assertOk();

        $comment = \App\Models\Comment::first();
        $this->assertNotNull($comment->audio);
        $this->assertNull($comment->body);
        $this->assertStringContainsString('<audio', (string) $response->json('html'));
    }

    public function test_a_comment_needs_text_or_a_recording(): void
    {
        $user = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $user->id, 'body' => 'بوست']);

        $this->actingAs($user)
            ->postJson('/posts/'.$post->id.'/comments', [])
            ->assertStatus(422);
    }

    public function test_same_client_id_is_stored_once_and_identical_texts_with_new_ids_are_both_kept(): void
    {
        [$me, $partner] = [\App\Models\User::factory()->create(), \App\Models\User::factory()->create()];
        $url = '/chat/@'.$partner->username;

        $first = $this->actingAs($me)->postJson($url, ['body' => 'هاي', 'client_id' => 'c1'])->json();
        $retry = $this->actingAs($me)->postJson($url, ['body' => 'هاي', 'client_id' => 'c1'])->json();
        $this->actingAs($me)->postJson($url, ['body' => 'هاي', 'client_id' => 'c2']);

        $this->assertSame($first['id'], $retry['id']);
        $this->assertSame('c1', $first['client_id']);
        $this->assertSame(2, \App\Models\Message::count());
    }

    public function test_image_goes_with_its_caption_and_markup_carries_the_client_id(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        [$me, $partner] = [\App\Models\User::factory()->create(), \App\Models\User::factory()->create()];

        $res = $this->actingAs($me)->post('/chat/@'.$partner->username, [
            'body' => 'صورة الجبل',
            'client_id' => 'img1',
            'image' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 100, 100),
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $m = \App\Models\Message::first();
        $this->assertSame('صورة الجبل', $m->body);
        $this->assertNotNull($m->image);
        $this->assertStringContainsString('data-client-id="img1"', $res->json('html'));
    }
}
