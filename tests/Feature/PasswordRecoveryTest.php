<?php

namespace Tests\Feature;

use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'file', 'services.turnstile.secret_key' => null]);
        $this->app->forgetInstance('session');
    }

    /** Read the maths question and timing token out of the real form. */
    private function humanForm(): array
    {
        $html = $this->get('/forgot-password')->assertOk()->getContent();
        preg_match('/تحقق بشري: كام (\d+) \+ (\d+)/u', $html, $math);

        return [
            'website' => '',
            'form_started' => time() - 10,
            'captcha' => isset($math[1]) ? (int) $math[1] + (int) $math[2] : 0,
        ];
    }

    public function test_a_forgotten_password_asks_the_admin_instead_of_promising_an_email(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->create(['email' => 'lost@example.com', 'username' => 'lost_one']);

        $res = $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'lost@example.com',
        ] + $this->humanForm())->assertRedirect();

        $res->assertSessionHas('status', fn ($s) => str_contains($s, 'باسورد مؤقت'));
        $this->assertSame(1, PasswordResetRequest::where('user_id', $user->id)->whereNull('handled_at')->count());
    }

    public function test_an_unknown_address_leaves_nothing_behind(): void
    {
        config(['mail.default' => 'log']);

        $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'nobody@example.com',
        ] + $this->humanForm())->assertRedirect();

        $this->assertSame(0, PasswordResetRequest::count());
    }

    public function test_the_admin_issues_a_temporary_password_and_clears_the_request(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['username' => 'locked_one', 'password' => Hash::make('old-pass')]);
        PasswordResetRequest::create(['user_id' => $user->id, 'identifier' => 'locked_one']);

        $this->actingAs($admin)
            ->post(route('admin.users.password', $user))
            ->assertRedirect()
            ->assertSessionHas('temp_password');

        $plain = session('temp_password');
        $this->assertTrue(Hash::check($plain, $user->fresh()->password));
        $this->assertNotNull(PasswordResetRequest::first()->handled_at);
    }

    public function test_a_normal_member_cannot_issue_passwords(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($member)->post(route('admin.users.password', $other))->assertForbidden();
    }
}
