<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Turnstile keys are typed in the admin dashboard, so a real key can be put
 * on the live site without a redeploy, and the widget appears by itself.
 */
class TurnstileKeysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SiteSettings::flush();
    }

    public function test_the_admin_saves_the_keys_and_the_login_page_shows_the_widget(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.settings'), [
            'turnstile_site_key' => '0x4AAAAAAREALKEY',
            'turnstile_secret_key' => '0x4AAAAAAREALSECRET',
        ])->assertRedirect();

        SiteSettings::flush();

        $this->assertSame('0x4AAAAAAREALKEY', SiteSettings::text(SiteSettings::TURNSTILE_SITE_KEY));

        // A guest sees the sign-in page, not a redirect home.
        auth()->logout();

        $this->get('/login')
            ->assertOk()
            ->assertSee('challenges.cloudflare.com/turnstile', false)
            ->assertSee('data-sitekey="0x4AAAAAAREALKEY"', false);
    }

    public function test_an_empty_secret_keeps_the_one_already_saved(): void
    {
        SiteSettings::putText(SiteSettings::TURNSTILE_SITE_KEY, '0x4AAAAAAREALKEY');
        SiteSettings::putText(SiteSettings::TURNSTILE_SECRET_KEY, '0x4AAAAAAREALSECRET');

        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.settings'), [
            'turnstile_site_key' => '0x4AAAAAANEWKEY',
            'turnstile_secret_key' => '',
        ])->assertRedirect();

        SiteSettings::flush();

        $this->assertSame('0x4AAAAAANEWKEY', SiteSettings::text(SiteSettings::TURNSTILE_SITE_KEY));
        $this->assertSame('0x4AAAAAAREALSECRET', SiteSettings::text(SiteSettings::TURNSTILE_SECRET_KEY));
    }

    public function test_the_test_keys_never_turn_the_widget_on(): void
    {
        SiteSettings::putText(SiteSettings::TURNSTILE_SITE_KEY, '1x00000000000000000000AA');
        SiteSettings::flush();

        $this->get('/login')->assertOk()->assertDontSee('challenges.cloudflare.com/turnstile', false);
    }
}
