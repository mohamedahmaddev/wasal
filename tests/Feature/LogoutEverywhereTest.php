<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * There was only ever "sign out on this device". If a phone goes missing there
 * was no way to cut the other sessions off.
 */
class LogoutEverywhereTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_settings_button_clears_every_token_and_signs_you_out(): void
    {
        $me = User::factory()->create();
        ApiToken::issue($me);
        ApiToken::issue($me, 'tablet');

        $this->actingAs($me)->post('/settings/logout-all')->assertRedirect(route('login'));

        $this->assertSame(0, ApiToken::where('user_id', $me->id)->count());
        $this->assertGuest();
    }

    public function test_the_app_endpoint_clears_every_token(): void
    {
        $me = User::factory()->create();
        [, $plain] = ApiToken::issue($me);
        ApiToken::issue($me, 'tablet');

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/auth/logout-all')
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(0, ApiToken::where('user_id', $me->id)->count());
    }

    public function test_the_settings_page_shows_the_button(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/settings')->assertOk()->assertSee('اخرج من كل الأجهزة', false);
    }
}
