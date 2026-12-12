<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cloudflare's test keys always pass and the widget prints "For testing only.
 * If seen, report to site owner" to every visitor, so a site still running on
 * them must not show the widget at all: a check that cannot fail is worse than
 * no check, and the notice looks like a broken page.
 */
class TurnstileTestKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_widget_is_not_shown_on_the_test_keys(): void
    {
        $this->assertFalse(config('services.turnstile.enabled'));

        foreach (['/login', '/register', '/forgot-password'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('cf-turnstile', false);
        }
    }

    public function test_signing_in_does_not_need_a_token_while_the_test_keys_are_in_place(): void
    {
        $me = User::factory()->create(['email' => 'a@example.com']);

        $this->get('/login');
        $answer = session('human_check_answer');
        $started = time() - 10;

        $res = $this->post('/login', [
            'login' => 'a@example.com',
            'password' => 'password',
            'captcha' => (string) $answer,
            'form_started' => $started,
            'website' => '',
        ]);

        $this->assertAuthenticatedAs($me->fresh());
        $this->assertTrue($res->isRedirect());
    }

    public function test_a_real_key_turns_the_check_back_on(): void
    {
        \App\Support\SiteSettings::flush();

        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => '0x4AAAAAAREALKEY',
            'services.turnstile.secret_key' => 'real-secret',
        ]);

        $this->get('/login')->assertOk()->assertSee('cf-turnstile', false);
    }
}
