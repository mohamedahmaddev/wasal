<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomeNoteTest extends TestCase
{
    use RefreshDatabase;

    private function challenge(): array
    {
        $c = $this->getJson('/api/v1/auth/challenge')->assertOk()->json();
        [$a, $b] = array_map('intval', explode(' + ', $c['question']));
        $this->travel(4)->seconds();

        return ['challenge' => $c['challenge'], 'captcha' => $a + $b];
    }

    public function test_a_new_account_gets_one_welcome_note_in_the_bell(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'نور',
            'username' => 'welcome_one',
            'email' => 'welcome_one@example.com',
            'password' => 'Password!123',
            'device_name' => 'test',
        ] + $this->challenge())->assertCreated();

        $user = User::where('username', 'welcome_one')->firstOrFail();
        $notes = $user->notifications()->get();

        $this->assertCount(1, $notes);
        $this->assertStringContainsString('أهلاً بيك في وصال', $notes->first()->data['message']);
        $this->assertSame('/', $notes->first()->data['url']);
        $this->assertSame('welcome', $notes->first()->data['kind']);

        // The note is on the page the bell opens, and it does not steal a filter.
        $html = $this->actingAs($user)->get(route('notifications'))->assertOk()->getContent();
        $this->assertStringContainsString('أهلاً بيك في وصال', $html);
        $this->assertCount(0, $user->notifications()->where('data->>kind', 'like')->get());
    }

    public function test_the_note_is_sent_once_and_only_to_the_new_account(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'نور',
            'username' => 'welcome_two',
            'email' => 'welcome_two@example.com',
            'password' => 'Password!123',
        ] + $this->challenge())->assertCreated();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'هدى',
            'username' => 'welcome_three',
            'email' => 'welcome_three@example.com',
            'password' => 'Password!123',
        ] + $this->challenge())->assertCreated();

        $this->assertSame(1, User::where('username', 'welcome_two')->first()->notifications()->count());
        $this->assertSame(1, User::where('username', 'welcome_three')->first()->notifications()->count());
    }
}
