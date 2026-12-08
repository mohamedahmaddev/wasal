<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Android build was published but nothing on the site pointed at it, so a
 * visitor had no way to find the app. This page is that way in.
 */
class AppDownloadTest extends TestCase
{
    use RefreshDatabase;

    private const RELEASE = 'https://github.com/mohamedahmaddev/wasal/releases/download/app-signed-20261208c/wasal-flutter.apk';

    public function test_a_visitor_can_open_the_app_page_and_get_the_file(): void
    {
        $res = $this->get('/mobile')->assertOk();

        $res->assertSee('تطبيق وصال للأندرويد', false);

        // The build is served from the release, so installing it never eats
        // the web host's bandwidth again.
        $res->assertSee(self::RELEASE, false);
    }

    public function test_the_old_file_address_still_leads_to_the_build(): void
    {
        $this->get('/download/wasal-flutter.apk')->assertRedirect(self::RELEASE);
    }

    public function test_the_app_path_avoids_the_websocket_prefix(): void
    {
        // nginx proxies /app* to Reverb, so the page must not live there.
        $this->assertSame('mobile', ltrim(route('app.download', [], false), '/'));
    }

    public function test_the_login_page_offers_the_app(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('app.download'), false);
    }

    public function test_the_sidebar_offers_the_app(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/')->assertOk()->assertSee(route('app.download'), false);
    }
}
