<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The admin hands out temporary passwords and the app tells people to change
 * them. Before this there was no screen anywhere to set a new one.
 */
class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_web_settings_page_changes_the_password(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);

        $this->actingAs($user)
            ->post('/settings/password', [
                'current_password' => 'old-password-1',
                'password' => 'new-password-9',
                'password_confirmation' => 'new-password-9',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('new-password-9', $user->fresh()->password));
    }

    public function test_the_web_refuses_a_wrong_current_password(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);

        $this->actingAs($user)
            ->post('/settings/password', [
                'current_password' => 'not-it',
                'password' => 'new-password-9',
                'password_confirmation' => 'new-password-9',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_the_api_changes_the_password_and_the_new_one_logs_in(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        [, $plain] = ApiToken::issue($user);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/settings/password', [
                'current_password' => 'old-password-1',
                'password' => 'new-password-9',
                'password_confirmation' => 'new-password-9',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $challenge = $this->getJson('/api/v1/auth/challenge')->json();
        [$a, $b] = array_map('intval', explode(' + ', $challenge['question']));
        $this->travel(4)->seconds();

        $this->postJson('/api/v1/auth/login', [
            'login' => $user->username,
            'password' => 'new-password-9',
            'challenge' => $challenge['challenge'],
            'captcha' => $a + $b,
        ])->assertOk();
    }

    public function test_the_api_refuses_a_wrong_current_password_and_a_short_one(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        [, $plain] = ApiToken::issue($user);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/settings/password', [
                'current_password' => 'not-it',
                'password' => 'new-password-9',
                'password_confirmation' => 'new-password-9',
            ])
            ->assertStatus(422);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/settings/password', [
                'current_password' => 'old-password-1',
                'password' => 'short',
                'password_confirmation' => 'short',
            ])
            ->assertStatus(422);

        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }
}
