<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The array session driver does not survive between test requests, and the
     * human check plants its answer in the session on the GET. Use the file
     * driver so a GET then POST behaves like a real browser.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'file', 'services.turnstile.secret_key' => null]);
        $this->app->forgetInstance('session');
    }

    /**
     * Load a form like a human would: the page plants the timing token and the
     * math challenge in the session, so read both back from the HTML.
     */
    private function humanForm(string $path = '/forgot-password'): array
    {
        $html = $this->get($path)->assertOk()->getContent();

        preg_match('/تحقق بشري: كام (\d+) \+ (\d+)/u', $html, $math);

        return [
            'website' => '',
            // A human needs a few seconds on the page; a test posts instantly.
            'form_started' => time() - 10,
            'captcha' => isset($math[1]) ? (int) $math[1] + (int) $math[2] : 0,
        ];
    }

    public function test_forgot_page_renders(): void
    {
        $this->get('/forgot-password')->assertOk()->assertSee('نسيت الباسورد', false);
    }

    public function test_reset_link_is_emailed_to_a_known_address(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);
        $this->post('/forgot-password', ['email' => 'known@example.com'] + $this->humanForm())
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unknown_address_gets_the_same_answer_and_no_mail(): void
    {
        Notification::fake();
        
        $this->post('/forgot-password', ['email' => 'nobody@example.com'] + $this->humanForm())
            ->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);
        $this->post('/forgot-password', ['email' => 'known@example.com'] + $this->humanForm());

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'known@example.com',
            'password' => 'NewPassw0rd!23',
            'password_confirmation' => 'NewPassw0rd!23',
        ] + $this->humanForm('/reset-password/'.$token))->assertRedirect('/login');

        $this->assertTrue(Hash::check('NewPassw0rd!23', $user->fresh()->password));
    }

    public function test_bad_token_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'known@example.com']);
        $before = $user->password;

        $this->post('/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'known@example.com',
            'password' => 'NewPassw0rd!23',
            'password_confirmation' => 'NewPassw0rd!23',
        ] + $this->humanForm('/reset-password/not-a-real-token'))->assertSessionHasErrors('email');

        $this->assertSame($before, $user->fresh()->password);
    }

    public function test_bot_without_human_check_is_blocked(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'known@example.com']);

        $this->post('/forgot-password', ['email' => 'known@example.com', 'captcha' => '7'])
            ->assertSessionHasErrors();

        Notification::assertNothingSent();
    }
}
