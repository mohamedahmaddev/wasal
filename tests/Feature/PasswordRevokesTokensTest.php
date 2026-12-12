<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A new password ends what the old one was holding open. */
class PasswordRevokesTokensTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_password_in_the_app_keeps_this_phone_and_drops_the_others(): void
    {
        $me = User::factory()->create(['password' => Hash::make('old-password')]);
        [, $here] = ApiToken::issue($me, 'this phone');
        [, $other] = ApiToken::issue($me, 'old tablet');

        $this->withHeaders(['Authorization' => 'Bearer '.$here])
            ->postJson('/api/v1/settings/password', [
                'current_password' => 'old-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertOk();

        // The phone that changed it still works; the other token is gone.
        $this->withHeaders(['Authorization' => 'Bearer '.$here])->getJson('/api/v1/me')->assertOk();
        $this->withHeaders(['Authorization' => 'Bearer '.$other])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_changing_the_password_on_the_site_drops_every_phone_token(): void
    {
        $me = User::factory()->create(['password' => Hash::make('old-password')]);
        [, $phone] = ApiToken::issue($me, 'phone');

        $this->actingAs($me)->post('/settings/password', [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $this->withHeaders(['Authorization' => 'Bearer '.$phone])->getJson('/api/v1/me')->assertUnauthorized();
    }
}
