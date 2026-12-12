<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    /** A forwarded Host header used to rewrite every link the site handed out. */
    public function test_a_forwarded_host_cannot_rewrite_the_sites_own_links(): void
    {
        $res = $this->withHeader('X-Forwarded-Host', 'evil.example')->get('/login');

        $res->assertOk();
        $this->assertStringNotContainsString('evil.example', (string) $res->getContent());
    }

    /** Changing address for every guess must not buy more guesses. */
    public function test_five_wrong_tries_lock_the_account_whatever_address_they_come_from(): void
    {
        $user = User::factory()->create([
            'email' => 'target@example.com',
            'username' => 'target',
            'password' => Hash::make('right-password'),
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $this->attempt('wrong-password', '203.0.113.'.$i);
        }

        // The right password now, from a brand new address: still shut.
        $this->attempt('right-password', '203.0.113.99');

        $this->assertGuest();
    }

    private function attempt(string $password, string $ip): void
    {
        $this->get('/login');
        $answer = session('human_check_answer');

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeader('X-Forwarded-For', $ip)
            ->post('/login', [
                'login' => 'target@example.com',
                'password' => $password,
                'captcha' => (string) $answer,
                'form_started' => time() - 10,
                'website' => '',
            ]);
    }
}
