<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The first five minutes: a new account gets one welcome screen with a photo,
 * a bio and people to follow, and it never comes back once it is done.
 */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $overrides = [])
    {
        // No Cloudflare in tests: the math challenge and the honeypot still run.
        config(['services.turnstile.secret_key' => null]);

        return $this->withSession(['human_check_answer' => 5])
            ->post('/register', array_merge([
                'name' => 'New Person',
                'username' => 'newperson',
                'email' => 'new@example.com',
                'password' => 'secret-pass-1',
                'password_confirmation' => 'secret-pass-1',
                'form_started' => time() - 10,
                'captcha' => 5,
            ], $overrides));
    }

    public function test_a_new_account_lands_on_the_welcome_screen(): void
    {
        $this->register()->assertRedirect(route('welcome'));

        $me = User::where('username', 'newperson')->firstOrFail();
        $this->assertNull($me->onboarded_at);
    }

    public function test_the_welcome_screen_offers_people_to_follow(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['name' => 'Suggested Person']);

        $res = $this->actingAs($me)->get('/welcome')->assertOk();
        $ids = collect($res->viewData('suggestions'))->pluck('id')->all();

        $this->assertContains($other->id, $ids);
    }

    public function test_saving_the_welcome_screen_follows_people_and_closes_it(): void
    {
        $me = User::factory()->create();
        $one = User::factory()->create();
        $two = User::factory()->create();

        $this->actingAs($me)->post('/welcome', [
            'bio' => 'مهندس وبحب القهوة',
            'follow' => [$one->id, $two->id],
        ])->assertRedirect(route('feed'));

        $me->refresh();
        $this->assertSame('مهندس وبحب القهوة', $me->bio);
        $this->assertNotNull($me->onboarded_at);
        $this->assertTrue($me->isFollowing($one));
        $this->assertTrue($me->isFollowing($two));

        // And it does not come back.
        $this->actingAs($me)->get('/welcome')->assertRedirect(route('feed'));
    }

    public function test_skipping_closes_the_welcome_screen_without_following_anyone(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->post('/welcome/skip')->assertRedirect(route('feed'));

        $me->refresh();
        $this->assertNotNull($me->onboarded_at);
        $this->assertFalse($me->isFollowing($other));
    }

    public function test_the_app_can_close_the_welcome_screen_too(): void
    {
        $me = User::factory()->create();
        [, $plain] = ApiToken::issue($me);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->postJson('/api/v1/onboarding/complete')
            ->assertOk()
            ->assertJsonPath('data.onboarded', true);

        $this->assertNotNull($me->refresh()->onboarded_at);
    }
}
