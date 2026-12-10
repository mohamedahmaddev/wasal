<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Handles are one handle: @Sara, @sara and @SARA all reach the same account.
 * The site stores them lowercase, opens them whatever case the link uses, and
 * the admin search finds them whatever case the admin types.
 */
class UsernameCaseTest extends TestCase
{
    use RefreshDatabase;

    private function challenge(): array
    {
        $c = $this->getJson('/api/v1/auth/challenge')->assertOk()->json();
        [$a, $b] = array_map('intval', explode(' + ', $c['question']));
        $this->travel(4)->seconds();

        return ['challenge' => $c['challenge'], 'captcha' => $a + $b];
    }

    public function test_a_signup_from_the_app_is_stored_lowercase(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sara Atef',
            'username' => 'Sara_Atef',
            'email' => 'Sara.Atef@example.com',
            'password' => 'secret-pass',
        ] + $this->challenge())->assertCreated();

        $this->assertDatabaseHas('users', ['username' => 'sara_atef']);
        $this->assertDatabaseMissing('users', ['username' => 'Sara_Atef']);
    }

    public function test_a_profile_opens_whatever_case_the_link_uses(): void
    {
        User::factory()->create(['username' => 'sara_atef']);

        $this->get('/@sara_atef')->assertOk();
        $this->get('/@Sara_Atef')->assertOk();
        $this->get('/@SARA_ATEF')->assertOk();
    }

    public function test_an_account_saved_with_mixed_case_still_opens_from_a_lowercase_link(): void
    {
        // Rows written before the rule existed can carry capitals.
        User::factory()->create(['username' => 'OldHandle']);

        $this->get('/@oldhandle')->assertOk();
        $this->get('/@OldHandle')->assertOk();
    }

    public function test_changing_the_handle_stores_it_lowercase(): void
    {
        $user = User::factory()->create(['username' => 'first_handle']);

        $this->actingAs($user)->put('/profile', [
            'name' => $user->name,
            'username' => 'NewHandle',
            'story_privacy' => 'everyone',
            'message_privacy' => 'followers',
        ])->assertRedirect();

        $this->assertSame('newhandle', $user->fresh()->username);
        $this->get('/@NewHandle')->assertOk();
    }

    public function test_the_admin_search_ignores_case(): void
    {
        $admin = User::factory()->create(['username' => 'boss', 'is_admin' => true]);
        User::factory()->create(['username' => 'MixedCase', 'name' => 'Mixed Case']);

        $this->actingAs($admin)
            ->get('/admin/users?q=mixedcase')
            ->assertOk()
            ->assertSee('MixedCase');
    }
}
