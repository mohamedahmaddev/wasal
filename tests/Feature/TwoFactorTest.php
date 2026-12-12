<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    /** Sign in on the site the way a person would, including the human check. */
    private function signIn(User $user, string $password = 'password')
    {
        $this->get('/login');
        $answer = session('human_check_answer');

        return $this->post('/login', [
            'login' => $user->email,
            'password' => $password,
            'captcha' => (string) $answer,
            'form_started' => time() - 10,
            'website' => '',
        ]);
    }

    /** The code the app would show right now. */
    private function currentCode(User $user): string
    {
        return Totp::code((string) $user->fresh()->two_factor_secret);
    }

    public function test_the_codes_match_the_reference_vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertSame('081804', Totp::code($secret, 1111111109));
        $this->assertTrue(Totp::verify($secret, '287082', 59));
        $this->assertFalse(Totp::verify($secret, '287083', 59));
        // One step of clock drift is forgiven, two are not.
        $this->assertTrue(Totp::verify($secret, Totp::code($secret, 89), 89 + 30));
        $this->assertFalse(Totp::verify($secret, Totp::code($secret, 89), 89 + 90));
    }

    public function test_setting_it_up_needs_a_code_from_the_app_before_it_counts(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post(route('settings.two-factor.enable'))->assertRedirect(route('settings.two-factor.show'));

        $me->refresh();
        $this->assertNotNull($me->two_factor_secret);
        $this->assertFalse($me->hasTwoFactor(), 'an unconfirmed secret must not be enforced');

        // The QR the app scans is served for this account only.
        $this->actingAs($me)->get(route('settings.two-factor.qr'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertFalse($me->fresh()->hasTwoFactor());

        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => $this->currentCode($me)])
            ->assertRedirect(route('settings.two-factor.show'))
            ->assertSessionHas('recovery_codes');

        $me->refresh();
        $this->assertTrue($me->hasTwoFactor());
        $this->assertCount(8, $me->two_factor_recovery_codes);
    }

    public function test_the_password_alone_does_not_sign_in_once_the_second_step_is_on(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->post(route('settings.two-factor.enable'));
        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => $this->currentCode($me)]);
        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        $res = $this->signIn($me);

        $res->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        // A wrong code leaves the door shut.
        $this->post(route('two-factor.store'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.store'), ['code' => $this->currentCode($me)])->assertRedirect(route('feed'));
        $this->assertAuthenticatedAs($me->fresh());
    }

    public function test_a_recovery_code_works_once_and_then_is_spent(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->post(route('settings.two-factor.enable'));
        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => $this->currentCode($me)]);
        $code = session('recovery_codes')[0];
        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        $this->signIn($me)->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.store'), ['code' => $code])->assertRedirect(route('feed'));
        $this->assertAuthenticatedAs($me->fresh());

        // The same sheet of paper does not open the door twice.
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->signIn($me)->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_turning_it_off_needs_the_password_and_ends_the_other_devices(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->post(route('settings.two-factor.enable'));
        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => $this->currentCode($me)]);
        [, $token] = ApiToken::issue($me, 'phone');

        $this->actingAs($me)->post(route('settings.two-factor.disable'), ['password' => 'wrong-one'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($me->fresh()->hasTwoFactor());

        $this->actingAs($me)->post(route('settings.two-factor.disable'), ['password' => 'password'])
            ->assertSessionHas('status');

        $me->refresh();
        $this->assertFalse($me->hasTwoFactor());
        $this->assertNull($me->two_factor_secret);
        // The phone that was signed in with a token has to sign in again.
        $this->assertSame(0, ApiToken::where('user_id', $me->id)->count());
    }

    public function test_the_app_cannot_skip_the_second_step(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->post(route('settings.two-factor.enable'));
        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => $this->currentCode($me)]);
        $this->app['auth']->forgetGuards();

        $challenge = $this->getJson('/api/v1/auth/challenge')->assertOk()->json();
        [$a, $b] = array_map('intval', explode(' + ', $challenge['question']));
        $answer = $a + $b;
        // The math challenge is only good after a moment, so a bot cannot answer instantly.
        $this->travel(4)->seconds();

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => $me->email,
            'password' => 'password',
            'challenge' => $challenge['challenge'],
            'captcha' => $answer,
            'device_name' => 'pixel',
        ]);

        // No token yet: only a challenge.
        $login->assertOk()->assertJsonPath('two_factor', true);
        $this->assertNull($login->json('token'));

        $pending = $login->json('challenge');

        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $pending, 'code' => '000000'])
            ->assertStatus(422);

        $ok = $this->postJson('/api/v1/auth/two-factor', ['challenge' => $pending, 'code' => $this->currentCode($me)]);
        $ok->assertOk();
        $this->assertNotNull($ok->json('token'));

        // The challenge is spent: replaying it does nothing.
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $pending, 'code' => $this->currentCode($me)])
            ->assertStatus(422);
    }

    public function test_the_app_can_turn_it_on_and_off_too(): void
    {
        $me = User::factory()->create();
        [, $plain] = ApiToken::issue($me, 'phone');
        $h = ['Authorization' => 'Bearer '.$plain];

        $this->withHeaders($h)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.two_factor', false);

        $setup = $this->withHeaders($h)->postJson('/api/v1/settings/two-factor')->assertOk();
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('data.otpauth'));

        $confirm = $this->withHeaders($h)->postJson('/api/v1/settings/two-factor/confirm', ['code' => $this->currentCode($me)]);
        $confirm->assertOk();
        $this->assertCount(8, $confirm->json('data.recovery_codes'));

        $this->withHeaders($h)->deleteJson('/api/v1/settings/two-factor', ['password' => 'nope'])->assertStatus(422);

        $off = $this->withHeaders($h)->deleteJson('/api/v1/settings/two-factor', ['password' => 'password'])->assertOk();
        $this->assertNotNull($off->json('token'));
        $this->assertFalse($me->fresh()->hasTwoFactor());
    }

    public function test_a_temporary_password_from_the_admin_also_clears_the_second_step(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $me = User::factory()->create();
        $this->actingAs($me)->post(route('settings.two-factor.enable'));
        $this->actingAs($me)->post(route('settings.two-factor.confirm'), ['code' => $this->currentCode($me)]);
        \App\Models\PasswordResetRequest::create(['user_id' => $me->id, 'identifier' => $me->email]);
        $this->app['auth']->forgetGuards();

        \Illuminate\Support\Facades\Log::spy();

        $this->actingAs($admin)->post(route('admin.users.password', $me))
            ->assertSessionHas('temp_password')
            ->assertSessionHas('temp_two_factor_off', true);

        // The door left a mark, and the owner heard about it.
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context) => $message === 'admin cleared two-step verification'
                && $context['admin_id'] === $admin->id
                && $context['user_id'] === $me->id)
            ->once();

        $temp = session('temp_password');
        $me->refresh();
        $this->assertFalse($me->hasTwoFactor());
        $this->assertSame(1, $me->unreadNotifications()->count());
        $this->assertStringContainsString('باسورد مؤقت', (string) $me->notifications()->first()->data['message']);

        // Locked out no more: the temp password alone gets in.
        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        $this->get('/login');
        $this->post('/login', [
            'login' => $me->email,
            'password' => $temp,
            'captcha' => (string) session('human_check_answer'),
            'form_started' => time() - 10,
            'website' => '',
        ])->assertRedirect(route('feed'));
        $this->assertAuthenticatedAs($me->fresh());
    }

    public function test_a_password_hashed_with_an_old_cost_is_refreshed_on_sign_in(): void
    {
        $me = User::factory()->create();
        // A hash made with a cheaper cost than the app uses now. The suite runs
        // bcrypt at 4 rounds, so the cheap one here is 4 and the app's is raised.
        $old = password_hash('password', PASSWORD_BCRYPT, ['cost' => 4]);
        $me->forceFill(['password' => $old])->save();
        config(['hashing.bcrypt.rounds' => 6]);
        \Illuminate\Support\Facades\Hash::clearResolvedInstances();
        app()->forgetInstance('hash');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::needsRehash($old));

        $this->signIn($me)->assertRedirect(route('feed'));
        $this->assertAuthenticatedAs($me->fresh());

        // Same password, new hash: the upgrade is what a normal sign-in does.
        $this->assertFalse(\Illuminate\Support\Facades\Hash::needsRehash($me->fresh()->password));
        $this->assertNotSame($old, $me->fresh()->password);
    }
}
