<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NativeAppHooksTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_has_the_app_permissions_card_hidden_until_the_native_app_shows_it(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('settings.index'))->assertOk()->getContent();

        $this->assertStringContainsString('id="app-permissions" style="display:none"', $html);
        $this->assertStringContainsString('data-perm-request', $html);
        $this->assertStringContainsString('data-perm-settings', $html);
    }

    public function test_native_hooks_are_inert_in_a_browser_and_notifications_stay_generic(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('feed'))->assertOk()->getContent();

        $this->assertStringContainsString('isNativePlatform', $html);
        $this->assertStringContainsString('window.wasalNotifyNative', $html);
        $this->assertStringContainsString("kind === 'message'", $html);
        // The lock-screen text never carries the sender or the message body.
        $this->assertStringNotContainsString('payload.message,', explode('window.wasalNotifyNative', $html)[1] ?? '');
    }

    public function test_unread_endpoint_reports_chat_and_notification_counts_for_the_poll_fallback(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('chat.unread'))
            ->assertOk()->assertJsonStructure(['count', 'notifications']);
    }

    public function test_pages_carry_a_message_tone_and_the_polling_safety_net(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('feed'))->assertOk()->getContent();

        $this->assertStringContainsString('window.wasalMessagePing = function', $html);
        $this->assertStringContainsString('setInterval(pollCounts, 8000)', $html);
    }
}
