<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A bell entry has to reach the phone when the app is closed. That is one push
 * per phone the account signed in on, addressed to that phone's own token.
 */
class FcmPushTest extends TestCase
{
    use RefreshDatabase;

    private function useServiceAccount(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        config(['services.firebase.credentials' => base64_encode(json_encode([
            'client_email' => 'push@wasal-app-9543c.iam.gserviceaccount.com',
            'private_key' => $pem,
            'project_id' => 'wasal-app-9543c',
        ]))]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fake', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/wasal-app-9543c/messages/1']),
        ]);
    }

    public function test_a_bell_entry_reaches_the_phone_of_the_person_it_is_for(): void
    {
        $this->useServiceAccount();

        $owner = User::factory()->create(['username' => 'fcm_owner']);
        $other = User::factory()->create(['username' => 'fcm_other']);
        DeviceToken::create(['user_id' => $owner->id, 'token' => 'tok-owner', 'platform' => 'android']);
        DeviceToken::create(['user_id' => $other->id, 'token' => 'tok-other', 'platform' => 'android']);

        $owner->notify(new \App\Notifications\SocialActivity(message: 'سارة عملت لايك على البوست بتاعك ❤️', url: '/posts/3'));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'messages:send')
            && $request['message']['token'] === 'tok-owner'
            && $request['message']['notification']['body'] === 'سارة عملت لايك على البوست بتاعك ❤️'
            && $request['message']['data']['url'] === '/posts/3');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'messages:send')
            && $request['message']['token'] === 'tok-other');
    }

    public function test_the_push_is_asked_for_with_the_service_account(): void
    {
        $this->useServiceAccount();

        $owner = User::factory()->create(['username' => 'fcm_token']);
        DeviceToken::create(['user_id' => $owner->id, 'token' => 'tok-sign', 'platform' => 'android']);

        $owner->notify(new \App\Notifications\SocialActivity(message: 'حد عمل ريبوست', url: '/posts/9'));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2.googleapis.com/token')
            && str_contains((string) $request['assertion'], '.'));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'messages:send')
            && $request->hasHeader('Authorization', 'Bearer ya29.fake'));
    }

    public function test_the_service_account_can_be_pasted_as_plain_json_too(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        config(['services.firebase.credentials' => json_encode([
            'client_email' => 'plain@wasal-app-9543c.iam.gserviceaccount.com',
            'private_key' => $pem,
            'project_id' => 'wasal-app-9543c',
        ])]);

        $this->assertTrue(app(FcmService::class)->configured());
    }

    public function test_a_stored_refresh_token_is_enough_to_send(): void
    {
        config(['services.firebase.credentials' => null]);
        config([
            'services.firebase.client_id' => 'client-123.apps.googleusercontent.com',
            'services.firebase.client_secret' => 'shh-secret',
        ]);
        \App\Models\PushCredential::create(['refresh_token' => 'refresh-abc']);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.refreshed']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/wasal-app-9543c/messages/2']),
        ]);

        $owner = User::factory()->create(['username' => 'fcm_refresh']);
        DeviceToken::create(['user_id' => $owner->id, 'token' => 'tok-refresh', 'platform' => 'android']);

        $owner->notify(new \App\Notifications\SocialActivity(message: 'وصلتك رسالة جديدة', url: '/chat'));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2.googleapis.com/token')
            && $request['grant_type'] === 'refresh_token'
            && $request['refresh_token'] === 'refresh-abc');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'messages:send')
            && $request['message']['token'] === 'tok-refresh'
            && $request->hasHeader('Authorization', 'Bearer ya29.refreshed'));
    }

    public function test_without_a_service_account_nothing_is_sent_and_nothing_breaks(): void
    {
        config(['services.firebase.credentials' => null]);
        Http::fake();

        $owner = User::factory()->create(['username' => 'fcm_off']);
        DeviceToken::create(['user_id' => $owner->id, 'token' => 'tok-off', 'platform' => 'android']);

        $owner->notify(new \App\Notifications\SocialActivity(message: 'رسالة من غير مفتاح', url: '/posts/1'));

        $this->assertFalse(app(FcmService::class)->configured());
        Http::assertNothingSent();
    }

    public function test_a_notification_that_never_touched_the_old_event_still_pushes(): void
    {
        $this->useServiceAccount();

        $owner = User::factory()->create(['username' => 'fcm_reminder']);
        DeviceToken::create(['user_id' => $owner->id, 'token' => 'tok-reminder', 'platform' => 'android']);

        // The reminder notifies directly, without the NotificationCreated event.
        $owner->notify(new \App\Notifications\SocialActivity(
            message: 'مناسبة قعدة بتبدأ بكره 🎉',
            url: '/events/3',
            kind: 'event',
        ));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'messages:send')
            && $request['message']['token'] === 'tok-reminder'
            && $request['message']['data']['url'] === '/events/3');
    }

    public function test_a_bell_entry_is_pushed_once_even_when_the_old_event_fires_too(): void
    {
        $this->useServiceAccount();

        $owner = User::factory()->create(['username' => 'fcm_once']);
        DeviceToken::create(['user_id' => $owner->id, 'token' => 'tok-once', 'platform' => 'android']);

        $owner->notify(new \App\Notifications\SocialActivity(message: 'حد عمل لايك', url: '/posts/4'));
        NotificationCreated::dispatch($owner->id, 'حد عمل لايك', '/posts/4', 1);

        $sent = 0;
        Http::assertSent(function ($request) use (&$sent) {
            if (str_contains($request->url(), 'messages:send') && $request['message']['token'] === 'tok-once') {
                $sent++;
            }

            return true;
        });

        $this->assertSame(1, $sent);
    }
}
