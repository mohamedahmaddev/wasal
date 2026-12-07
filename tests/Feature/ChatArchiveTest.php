<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Archiving hides a conversation instead of deleting it: it leaves the list,
 * waits in its own section, and comes back on its own when the other person
 * writes again.
 */
class ChatArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function pair(): array
    {
        $me = User::factory()->create(['name' => 'مريم تجربة', 'username' => 'maryam_arch']);
        $friend = User::factory()->create(['name' => 'سارة أرشيف', 'username' => 'sara_arch']);
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'رسالة قديمة', 'kind' => 'text']);

        return [$me, $friend];
    }

    public function test_archiving_moves_the_conversation_into_its_own_section(): void
    {
        [$me, $friend] = $this->pair();

        $this->actingAs($me)->get('/chat')->assertOk()->assertDontSee('المحادثات المؤرشفة');

        $this->actingAs($me)->post(route('chat.archive', $friend))->assertRedirect();

        $html = $this->actingAs($me)->get('/chat')->assertOk()->getContent();
        $this->assertStringContainsString('المحادثات المؤرشفة', $html);
        $this->assertStringContainsString('سارة أرشيف', $html);
        $this->assertStringNotContainsString('رسالة قديمة', $html);

        $this->actingAs($me)->post(route('chat.unarchive', $friend))->assertRedirect();
        $this->actingAs($me)->get('/chat')->assertOk()->assertDontSee('المحادثات المؤرشفة');
    }

    public function test_an_archived_only_list_does_not_claim_there_are_no_conversations(): void
    {
        [$me, $friend] = $this->pair();

        $this->actingAs($me)->post(route('chat.archive', $friend))->assertRedirect();

        $html = $this->actingAs($me)->get('/chat')->assertOk()->getContent();
        $this->assertStringContainsString('المحادثات المؤرشفة', $html);
        // The empty state would read as "you have no conversations at all".
        $this->assertStringNotContainsString('مفيش محادثات لسه', $html);
        $this->assertStringContainsString('مفيش محادثات مفتوحة', $html);
    }

    public function test_a_new_message_brings_it_back_by_itself(): void
    {
        [$me, $friend] = $this->pair();

        $this->actingAs($me)->post(route('chat.archive', $friend))->assertRedirect();

        $this->travel(2)->minutes();
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'رسالة جديدة', 'kind' => 'text']);

        $html = $this->actingAs($me)->get('/chat')->assertOk()->getContent();
        $this->assertStringContainsString('رسالة جديدة', $html);
        $this->assertStringNotContainsString('المحادثات المؤرشفة', $html);
    }

    public function test_the_app_can_archive_and_restore_through_the_api(): void
    {
        [$me, $friend] = $this->pair();
        [, $plain] = ApiToken::issue($me);
        $app = ['Authorization' => "Bearer $plain"];

        $this->withHeaders($app)->getJson("/api/v1/chats/{$friend->username}/archive")
            ->assertOk()->assertJsonPath('archived', false);

        $this->withHeaders($app)->putJson("/api/v1/chats/{$friend->username}/archive")
            ->assertOk()->assertJsonPath('archived', true);

        $this->withHeaders($app)->getJson("/api/v1/chats/{$friend->username}/archive")
            ->assertOk()->assertJsonPath('archived', true);

        $this->withHeaders($app)->deleteJson("/api/v1/chats/{$friend->username}/archive")
            ->assertOk()->assertJsonPath('archived', false);
    }
}
