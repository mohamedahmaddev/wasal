<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSoundTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_has_the_sound_engine_toggle_and_rings_on_notifications_and_messages(): void
    {
        $me = User::factory()->create();

        foreach ([route('feed'), route('settings.index')] as $url) {
            $html = $this->actingAs($me)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('window.wasalPing = function', $html, $url);
            $this->assertStringContainsString('data-sound-toggle', $html, $url);
            $this->assertStringContainsString("'pointerdown'", $html, $url);
            $this->assertStringContainsString("localStorage.getItem(KEY) !== 'off'", $html, $url);
            $this->assertStringContainsString('window.wasalPing();', $html, $url);   // socket handlers ring
        }
    }

    public function test_chat_page_keeps_working_without_its_own_duplicate_toggle(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $html = $this->actingAs($me)->get(route('chat.show', $other))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'window.wasalPing = function'));
        $this->assertStringNotContainsString('id="sound-toggle"', $html);
    }
}
