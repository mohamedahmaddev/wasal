<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** My data has to come out in one file I can keep, without asking anyone. */
class AccountExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_settings_page_hands_over_a_file_with_my_data(): void
    {
        $me = User::factory()->create(['username' => 'maryam', 'name' => 'مريم']);
        Post::create(['user_id' => $me->id, 'body' => 'أول بوست']);

        $response = $this->actingAs($me)->get('/settings/export')->assertOk();

        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('wasal-maryam-', (string) $response->headers->get('Content-Disposition'));

        $body = $response->json();
        $this->assertSame('maryam', $body['account']['username']);
        $this->assertSame(1, $body['counts']['posts']);
        $this->assertSame('أول بوست', $body['posts'][0]['body']);
    }

    public function test_the_app_gets_the_same_data(): void
    {
        $me = User::factory()->create(['username' => 'maryam']);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me/export')
            ->assertOk()
            ->assertJsonPath('data.account.username', 'maryam');
    }

    public function test_a_stranger_cannot_export_my_data(): void
    {
        $me = User::factory()->create();

        $this->getJson('/api/v1/me/export')->assertUnauthorized();
        $this->get('/settings/export')->assertRedirect('/login');
        $this->assertNotNull($me->id);
    }
}
