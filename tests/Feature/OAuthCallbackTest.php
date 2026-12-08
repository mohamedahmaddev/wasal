<?php

namespace Tests\Feature;

use App\Models\PushCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The consent screen comes back with a code, the server trades it for a
 * refresh token, and that token is the only thing kept.
 */
class OAuthCallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.firebase.client_id' => 'client-123.apps.googleusercontent.com',
            'services.firebase.client_secret' => 'shh-secret',
            'services.firebase.redirect_uri' => 'https://wasal.alwaysdata.net/oauth/google/callback',
        ]);
    }

    public function test_the_redirect_uri_follows_the_app_host_when_no_env_value_is_set(): void
    {
        config(['services.firebase.redirect_uri' => null]);

        $this->assertSame(url('/oauth/google/callback'), PushCredential::redirectUri());
    }

    private function signedUrl(array $params = []): string
    {
        return URL::temporarySignedRoute('oauth.google.callback', now()->addMinutes(10), $params);
    }

    public function test_a_signed_callback_stores_the_refresh_token_encrypted(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.x', 'refresh_token' => 'refresh-abc']),
        ]);

        $this->get($this->signedUrl(['code' => 'the-code']))
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => true]);

        $this->assertSame('refresh-abc', PushCredential::current()->refresh_token);

        // At rest it is ciphertext, not the token itself.
        $raw = DB::table('push_credentials')->value('refresh_token');
        $this->assertNotSame('refresh-abc', $raw);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2.googleapis.com/token')
            && $request['code'] === 'the-code'
            && $request['grant_type'] === 'authorization_code');
    }

    public function test_an_unsigned_url_is_refused(): void
    {
        Http::fake();

        $this->get('/oauth/google/callback?code=stolen')->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, PushCredential::count());
    }

    public function test_a_refused_consent_stores_nothing(): void
    {
        Http::fake();

        $this->get($this->signedUrl(['error' => 'access_denied']))
            ->assertStatus(400)
            ->assertJson(['ok' => false]);

        $this->assertSame(0, PushCredential::count());
    }

    public function test_a_code_that_buys_no_refresh_token_stores_nothing(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        $this->get($this->signedUrl(['code' => 'expired']))->assertStatus(400);

        $this->assertSame(0, PushCredential::count());
    }

    public function test_the_state_from_the_start_route_is_accepted(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'refresh-from-consent']),
        ]);

        $admin = \App\Models\User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.push.connect'))->assertRedirectContains('accounts.google.com');

        $state = session('oauth_state');
        $this->assertIsString($state);

        $this->get('/oauth/google/callback?code=ok-code&state='.$state)->assertOk();

        $this->assertSame('refresh-from-consent', PushCredential::current()->refresh_token);
    }

    public function test_a_wrong_state_is_refused(): void
    {
        Http::fake();

        $admin = \App\Models\User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.push.connect'));

        $this->get('/oauth/google/callback?code=ok-code&state=not-the-one')->assertForbidden();

        Http::assertNothingSent();
    }
}
