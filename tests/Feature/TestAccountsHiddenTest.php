<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The throwaway accounts we made while building are not people: they stay out
 * of the lists where someone goes looking for people to follow.
 */
class TestAccountsHiddenTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggestions_skip_a_throwaway_account(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['username' => 'sara_real', 'email' => 'sara@gmail.com']);
        User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);

        $names = app(UserRepositoryInterface::class)->suggestionsFor($me, 10)->pluck('username')->all();

        $this->assertContains('sara_real', $names);
        $this->assertNotContains('chatemptyzyz5s', $names);
    }

    public function test_the_people_page_skips_a_throwaway_account(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['username' => 'sara_real', 'email' => 'sara@gmail.com']);
        User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);

        $this->actingAs($me)->get('/people')
            ->assertOk()
            ->assertSee('sara_real')
            ->assertDontSee('chatemptyzyz5s');
    }

    public function test_the_app_people_list_skips_a_throwaway_account(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['username' => 'sara_real', 'email' => 'sara@gmail.com']);
        User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);

        [, $token] = ApiToken::issue($me);

        $usernames = collect(
            $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/people')->assertOk()->json('users')
        )->pluck('username')->all();

        $this->assertContains('sara_real', $usernames);
        $this->assertNotContains('chatemptyzyz5s', $usernames);
    }

    public function test_a_throwaway_account_can_still_be_opened_by_its_link(): void
    {
        // Hiding it from lists is not deleting it: the account still resolves.
        $test = User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);

        $this->get('/@chatemptyzyz5s')->assertOk()->assertSee($test->name);
    }
}
