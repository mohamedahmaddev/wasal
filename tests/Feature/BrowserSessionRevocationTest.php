<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class BrowserSessionRevocationTest extends TestCase
{
    use RefreshDatabase;

    private string $sessionDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sessionDir = sys_get_temp_dir().'/wasal-session-test-'.Str::random(16);
        File::makeDirectory($this->sessionDir);
        config(['session.driver' => 'file', 'session.files' => $this->sessionDir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sessionDir);
        parent::tearDown();
    }

    private function browser(User $user): string
    {
        $this->newRequest();
        $store = app('session.store');
        $store->setId(null);
        $store->put(Auth::guard('web')->getName(), $user->id);
        $store->save();

        return $store->getId();
    }

    private function newRequest(?string $session = null): void
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->defaultCookies = [];
        if ($session) {
            $this->withCookie(config('session.cookie'), $session);
        }
    }

    public function test_web_sign_out_everywhere_closes_both_browsers_and_its_app_sessions_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $first = $this->browser($user);
        $second = $this->browser($user);
        $unrelated = $this->browser($other);
        [$token] = ApiToken::issue($user);
        [$otherToken] = ApiToken::issue($other);

        $this->newRequest($second);
        $this->get('/settings')->assertOk();
        $this->newRequest($first);
        $this->post('/settings/logout-all')->assertRedirect(route('login'));
        $this->newRequest($second);
        $this->get('/settings')->assertRedirect(route('login'));
        $this->newRequest($unrelated);
        $this->get('/settings')->assertOk();
        $this->assertModelMissing($token);
        $this->assertModelExists($otherToken);
    }

    public function test_a_password_change_keeps_this_browser_and_ends_the_other_browser(): void
    {
        $user = User::factory()->create(['password' => 'previous-password']);
        $first = $this->browser($user);
        $second = $this->browser($user);
        $this->newRequest($first);
        $result = $this->post('/settings/password', [
            'current_password' => 'previous-password',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertRedirect();
        $current = $result->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($first, $current);
        $this->newRequest($current);
        $this->get('/settings')->assertOk();
        $this->newRequest($second);
        $this->get('/settings')->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('replacement-password', $user->fresh()->password));
    }

    public function test_the_user_can_sign_in_again_normally_after_a_browser_revocation(): void
    {
        $user = User::factory()->create(['password' => 'test-password']);
        $user->revokeBrowserSessions();
        $this->newRequest();
        $first = $this->get('/login')->assertOk();
        $cookie = $first->getCookie(config('session.cookie'))->getValue();
        $answer = session('human_check_answer');
        $this->newRequest($cookie);
        $new = $this->post('/login', [
            'login' => $user->email,
            'password' => 'test-password',
            'captcha' => $answer,
            'form_started' => time() - 10,
        ])->assertRedirect(route('feed'));
        $this->newRequest($new->getCookie(config('session.cookie'))->getValue());
        $this->get('/settings')->assertOk();
    }

    public function test_editing_a_profile_does_not_change_its_password(): void
    {
        $user = User::factory()->create(['password' => 'test-password']);
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'username' => $user->username,
            'bio' => 'Updated profile',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertRedirect(route('profile.show', $user));
        $this->assertSame('Updated profile', $user->fresh()->bio);
        $this->assertTrue(Hash::check('test-password', $user->fresh()->password));
    }

    public function test_app_only_sign_out_everywhere_leaves_a_browser_unchanged(): void
    {
        $user = User::factory()->create();
        $browser = $this->browser($user);
        [, $token] = ApiToken::issue($user);
        $this->newRequest();
        $this->postJson('/api/v1/auth/logout-all', headers: ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->newRequest($browser);
        $this->get('/settings')->assertOk();
    }
}
