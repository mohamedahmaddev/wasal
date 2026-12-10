<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatInteractionsTest extends TestCase
{
    use RefreshDatabase;

    private function pair(): array
    {
        return [
            User::factory()->create(['message_privacy' => 'everyone']),
            User::factory()->create(['message_privacy' => 'everyone']),
        ];
    }

    private function msg(User $from, User $to, string $body = 'hi'): Message
    {
        return Message::create(['sender_id' => $from->id, 'receiver_id' => $to->id, 'body' => $body, 'kind' => 'text']);
    }

    public function test_reply_quotes_a_message_from_the_same_conversation_only(): void
    {
        [$me, $you] = $this->pair();
        $outsider = User::factory()->create(['message_privacy' => 'everyone']);
        $mine = $this->msg($you, $me, 'السؤال');
        $foreign = $this->msg($outsider, $you, 'سر');

        $ok = $this->actingAs($me)->postJson('/chat/@'.$you->username, ['body' => 'الرد', 'reply_to_id' => $mine->id])->assertOk();
        $this->assertStringContainsString('السؤال', $ok->json('html'));
        $this->assertSame($mine->id, Message::where('body', 'الرد')->first()->reply_to_id);

        $this->actingAs($me)->postJson('/chat/@'.$you->username, ['body' => 'خدعة', 'reply_to_id' => $foreign->id])->assertOk();
        $this->assertNull(Message::where('body', 'خدعة')->first()->reply_to_id);
    }

    public function test_reaction_adds_changes_and_toggles_off(): void
    {
        [$me, $you] = $this->pair();
        $m = $this->msg($you, $me);
        $url = '/chat/@'.$you->username.'/messages/'.$m->id.'/react';

        $this->actingAs($me)->postJson($url, ['emoji' => '❤️'])->assertOk()->assertJsonPath('id', $m->id);
        $this->assertSame('❤️', MessageReaction::first()->emoji);

        $this->actingAs($me)->postJson($url, ['emoji' => '😂'])->assertOk();
        $this->assertSame(1, MessageReaction::count());
        $this->assertSame('😂', MessageReaction::first()->emoji);

        $this->actingAs($me)->postJson($url, ['emoji' => '😂'])->assertOk();
        $this->assertSame(0, MessageReaction::count());
    }

    public function test_reaction_rejects_text_and_strangers(): void
    {
        [$me, $you] = $this->pair();
        $stranger = User::factory()->create();
        $m = $this->msg($you, $me);

        $this->actingAs($me)->postJson('/chat/@'.$you->username.'/messages/'.$m->id.'/react', ['emoji' => 'hello'])->assertStatus(422);
        $this->actingAs($stranger)->postJson('/chat/@'.$you->username.'/messages/'.$m->id.'/react', ['emoji' => '👍'])->assertNotFound();
    }

    public function test_other_side_sees_a_reaction_through_the_poller(): void
    {
        [$me, $you] = $this->pair();
        $m = $this->msg($me, $you);
        $since = now()->timestamp;
        $this->travel(5)->seconds();

        $this->actingAs($you)->postJson('/chat/@'.$me->username.'/messages/'.$m->id.'/react', ['emoji' => '🔥'])->assertOk();

        $html = $this->actingAs($me)->get('/chat/@'.$you->username.'/messages?after='.$m->id.'&since='.$since)->assertOk()->getContent();
        $this->assertStringContainsString('data-rx="🔥"', $html);
    }

    public function test_delete_for_me_hides_only_for_me(): void
    {
        [$me, $you] = $this->pair();
        $m = $this->msg($you, $me);

        $this->actingAs($me)->postJson('/chat/@'.$you->username.'/messages/delete', ['ids' => [$m->id], 'scope' => 'me'])->assertOk();

        $this->actingAs($me)->get('/chat/@'.$you->username)->assertDontSee('data-msg-id="'.$m->id.'"', false);
        $this->actingAs($you)->get('/chat/@'.$me->username)->assertSee('data-msg-id="'.$m->id.'"', false);
    }

    public function test_delete_for_everyone_only_works_on_own_messages(): void
    {
        [$me, $you] = $this->pair();
        $mine = $this->msg($me, $you, 'بتاعتي');
        $theirs = $this->msg($you, $me, 'بتاعتهم');

        $res = $this->actingAs($me)->postJson('/chat/@'.$you->username.'/messages/delete', ['ids' => [$mine->id, $theirs->id], 'scope' => 'all'])->assertOk();

        $this->assertSame([$mine->id], $res->json('ids'));
        $this->assertNotNull($mine->fresh()->deleted_at);
        $this->assertNull($mine->fresh()->body);
        $this->assertNull($theirs->fresh()->deleted_at);

        $this->actingAs($you)->get('/chat/@'.$me->username)->assertSee('رسالة اتمسحت')->assertDontSee('بتاعتي');
    }

    public function test_sender_can_edit_own_text_and_other_side_sees_the_marker(): void
    {
        [$me, $you] = $this->pair();
        $m = $this->msg($me, $you, 'قديم');

        $res = $this->actingAs($me)->putJson('/chat/@'.$you->username.'/messages/'.$m->id, ['body' => 'جديد'])->assertOk();
        $this->assertStringContainsString('جديد', $res->json('html'));
        $this->assertStringContainsString('data-edited', $res->json('html'));
        $this->assertNotNull($m->fresh()->edited_at);

        $html = $this->actingAs($you)->get('/chat/@'.$me->username)->assertOk()->getContent();
        $this->assertStringContainsString('data-edited', $html);
    }

    public function test_edit_is_limited_to_the_sender_text_and_live_messages(): void
    {
        [$me, $you] = $this->pair();
        $theirs = $this->msg($you, $me, 'x');
        $gone = $this->msg($me, $you, 'y');
        $gone->forceFill(['deleted_at' => now(), 'body' => null])->save();
        $like = Message::create(['sender_id' => $me->id, 'receiver_id' => $you->id, 'kind' => 'like']);

        $this->actingAs($me)->putJson('/chat/@'.$you->username.'/messages/'.$theirs->id, ['body' => 'z'])->assertForbidden();
        $this->actingAs($me)->putJson('/chat/@'.$you->username.'/messages/'.$gone->id, ['body' => 'z'])->assertStatus(422);
        $this->actingAs($me)->putJson('/chat/@'.$you->username.'/messages/'.$like->id, ['body' => 'z'])->assertStatus(422);
        $this->actingAs($me)->putJson('/chat/@'.$you->username.'/messages/'.$theirs->id.'x', ['body' => 'z'])->assertNotFound();
        $this->assertSame('x', $theirs->fresh()->body);
    }

    public function test_opening_a_conversation_tells_the_sender_their_messages_were_read(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\MessagesRead::class]);
        [$me, $you] = $this->pair();
        $this->msg($me, $you);

        $this->actingAs($you)->get('/chat/@'.$me->username)->assertOk();
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\MessagesRead::class, fn ($e) => $e->senderId === $me->id && $e->readerId === $you->id);

        // Nothing unread any more: reopening is silent.
        \Illuminate\Support\Facades\Event::fake([\App\Events\MessagesRead::class]);
        $this->actingAs($you)->get('/chat/@'.$me->username)->assertOk();
        \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\MessagesRead::class);
    }

    public function test_inline_editor_clicks_do_not_open_the_message_menu(): void
    {
        [$me, $you] = $this->pair();
        $html = $this->actingAs($me)->get('/chat/@'.$you->username)->assertOk()->getContent();
        $js = (string) file_get_contents(public_path('js/chat.js'));

        // The page loads the module, and the module carries the wiring.
        $this->assertStringContainsString('js/chat.js', $html);
        $this->assertStringContainsString("e.target.closest('.msg-edit')", $js);
    }
}
