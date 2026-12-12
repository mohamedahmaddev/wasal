<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebTypingTest extends TestCase
{
    use RefreshDatabase;

    public function test_typing_is_visible_only_to_the_recipient_and_clears_on_stop_or_expiry(): void
    {
        $sender = User::factory()->create(['presence_privacy' => 'everyone']);
        $recipient = User::factory()->create();
        $other = User::factory()->create();
        $last = Message::create(['sender_id' => $sender->id, 'receiver_id' => $recipient->id, 'body' => 'Hello']);
        $state = route('chat.messages', ['user' => $sender, 'after' => $last->id]);
        $typing = route('chat.typing', $recipient);

        $this->actingAs($sender)->postJson($typing, ['typing' => true])->assertNoContent();
        $this->actingAs($recipient)->get($state)->assertNoContent()->assertHeader('X-Wasal-Typing', '1');
        $this->actingAs($other)->get($state)->assertNoContent()->assertHeader('X-Wasal-Typing', '0');

        $this->actingAs($sender)->postJson($typing, ['typing' => false])->assertNoContent();
        $this->actingAs($recipient)->get($state)->assertHeader('X-Wasal-Typing', '0');
        $this->actingAs($sender)->postJson($typing, ['typing' => true])->assertNoContent();
        $this->travel(8)->seconds();
        $this->actingAs($recipient)->get($state)->assertHeader('X-Wasal-Typing', '0');
    }

    public function test_hiding_presence_stops_publish_and_hides_any_previously_set_flag(): void
    {
        $sender = User::factory()->create(['presence_privacy' => 'everyone']);
        $recipient = User::factory()->create();
        $typing = route('chat.typing', $recipient);
        $this->actingAs($sender)->postJson($typing, ['typing' => true])->assertNoContent();
        $sender->forceFill(['presence_privacy' => 'nobody'])->save();
        $this->actingAs($sender)->postJson($typing, ['typing' => true])->assertForbidden();
        $this->actingAs($recipient)->get(route('chat.messages', $sender))->assertHeader('X-Wasal-Typing', '0');
    }
}
