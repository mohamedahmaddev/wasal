<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An empty thread offers a way in instead of a blank page. */
class ChatFirstMessageTest extends TestCase
{
    use RefreshDatabase;

    private function pair(): array
    {
        $me = User::factory()->create(['name' => 'مريم تجربة', 'username' => 'maryam_first']);
        $friend = User::factory()->create(['name' => 'سارة أول', 'username' => 'sara_first']);

        return [$me, $friend];
    }

    public function test_an_empty_thread_shows_openers_he_can_send(): void
    {
        [$me, $friend] = $this->pair();

        $this->actingAs($me)->get("/chat/@{$friend->username}")->assertOk()
            ->assertSee('لسه مفيش رسايل بينكم')
            ->assertSee('إزيك؟')
            ->assertSee('شفت البوست بتاعك وعجبني')
            ->assertSee('id="first-message"', false);
    }

    public function test_a_thread_with_messages_does_not_show_them(): void
    {
        [$me, $friend] = $this->pair();
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'أهلاً بيك', 'kind' => 'text']);

        $html = $this->actingAs($me)->get("/chat/@{$friend->username}")->assertOk()->getContent();
        $this->assertStringNotContainsString('id="first-message"', $html);
        $this->assertStringNotContainsString('لسه مفيش رسايل بينكم', $html);
    }
}
