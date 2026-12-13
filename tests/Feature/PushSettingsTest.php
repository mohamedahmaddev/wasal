<?php

namespace Tests\Feature;

use App\Models\PushCredential;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The push key can be handed to the server from inside the site. */
class PushSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** A real RSA key, so the JWT signing in FcmService actually runs. */
    private function keyJson(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return (string) json_encode([
            'type' => 'service_account',
            'project_id' => 'wasal-app-9543c',
            'client_email' => 'push@wasal-app-9543c.iam.gserviceaccount.com',
            'private_key' => $pem,
        ]);
    }

    public function test_the_page_is_for_admins_only(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get(route('admin.push'))->assertForbidden();
    }

    public function test_a_service_account_key_is_stored_encrypted(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.push.save'), ['service_account' => $this->keyJson()])
            ->assertRedirect();

        $this->assertSame(
            'push@wasal-app-9543c.iam.gserviceaccount.com',
            json_decode((string) PushCredential::serviceAccount(), true)['client_email'],
        );

        $raw = (string) \DB::table('push_credentials')->value('service_account');
        $this->assertStringNotContainsString('service_account', $raw);
        $this->assertTrue(app(FcmService::class)->configured());
    }

    public function test_a_bad_file_is_refused(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.push.save'), ['service_account' => 'hello'])
            ->assertSessionHasErrors('service_account');

        $this->assertNull(PushCredential::serviceAccount());
    }

    public function test_failed_validation_does_not_flash_push_secrets(): void
    {
        $this->actingAs($this->admin())->from(route('admin.push'))->post(route('admin.push.save'), [
            'client_id' => str_repeat('a', 256),
            'service_account' => 'fixture-service-key',
            'client_secret' => 'fixture-client-secret',
        ])->assertRedirect(route('admin.push'))->assertSessionHasErrors('client_id');
        $this->assertNull(session()->getOldInput('service_account'));
        $this->assertNull(session()->getOldInput('client_secret'));
    }

    public function test_the_probe_reports_what_google_said(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.push.save'), ['service_account' => $this->keyJson()]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fake', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response([
                'error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]],
            ], 404),
        ]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.push.probe'), ['token' => 'fixture-device-token'])
            ->assertOk()
            ->assertJsonPath('status', 404)
            ->assertJsonPath('error', 'NOT_FOUND')
            ->assertJsonPath('ok', false)
            ->assertJsonPath('project', 'wasal-app-9543c')
            ->assertJsonMissingPath('token');
        $this->assertArrayNotHasKey('token', \Illuminate\Support\Facades\Cache::get('push_probe'));
        $this->assertStringNotContainsString('fixture-device-token', json_encode(\Illuminate\Support\Facades\Cache::get('push_probe')));
        $this->getJson(route('admin.push.probe'))->assertMethodNotAllowed();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'messages:send'));

        // The page shows the last answer, so a reload does not lose it.
        $this->actingAs($this->admin())
            ->get(route('admin.push'))
            ->assertOk()
            ->assertSee('نتيجة التجربة');
    }
}
