<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The chat header on a phone: calls and search stay on the bar, the quieter
 * actions live in one menu. Seven round buttons pushed the partner's name into
 * a second line at 430px wide.
 */
class ChatHeaderMenuTest extends TestCase
{
    use RefreshDatabase;

    private function chat(): \Illuminate\Testing\TestResponse
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone', 'name' => 'سارة إبراهيم']);

        return $this->actingAs($me)->get('/chat/@'.$partner->username);
    }

    public function test_the_bar_keeps_only_the_call_and_the_search(): void
    {
        $html = $this->chat()->assertOk()->getContent();

        $bar = substr($html, (int) strpos($html, 'ms-auto'), 1200);

        $this->assertStringContainsString('data-call="audio"', $bar);
        $this->assertStringContainsString('id="search-btn"', $bar);
        // The rest moved into the menu.
        $this->assertStringNotContainsString('data-call="video"', $bar);
        $this->assertStringNotContainsString('id="pin-btn"', $bar);
    }

    public function test_the_menu_holds_the_quieter_actions(): void
    {
        $html = $this->chat()->assertOk()->getContent();

        $menu = substr($html, (int) strpos($html, 'id="chat-more"'), 6000);

        $this->assertStringContainsString('data-call="video"', $menu);
        $this->assertStringContainsString(__('وسائط المحادثة'), $menu);
        $this->assertStringContainsString('id="pin-btn"', $menu);
        $this->assertStringContainsString('id="mute-btn"', $menu);
        $this->assertStringContainsString('id="archive-btn"', $menu);
    }

    public function test_a_pinned_chat_says_so_in_the_menu(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);
        \App\Models\ChatPin::create(['user_id' => $me->id, 'pinned_user_id' => $partner->id]);

        $this->actingAs($me)->get('/chat/@'.$partner->username)
            ->assertOk()
            ->assertSee(__('إلغاء التثبيت'));
    }
}
