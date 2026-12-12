<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The website has let an event carry a cover picture since the start; the phone
 * could only look at it. The host can now set one from the app too.
 */
class ApiEventCoverTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $host): Event
    {
        return Event::create([
            'user_id' => $host->id,
            'title' => 'حفلة الشارع',
            'starts_at' => now()->addDays(4)->startOfHour(),
            'privacy' => 'public',
        ]);
    }

    public function test_the_host_sets_a_cover_from_the_app(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        [, $token] = ApiToken::issue($host);

        $body = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/cover', [
                'image' => UploadedFile::fake()->image('cover.jpg', 1200, 500),
            ])
            ->assertOk()
            ->json();

        $this->assertNotEmpty($event->fresh()->cover);
        $this->assertNotEmpty($body['data']['cover']);
    }

    public function test_someone_else_cannot_set_the_cover(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        $stranger = User::factory()->create();
        [, $token] = ApiToken::issue($stranger);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/cover', [
                'image' => UploadedFile::fake()->image('cover.jpg', 1200, 500),
            ])
            ->assertForbidden();

        $this->assertNull($event->fresh()->cover);
    }

    public function test_a_second_cover_replaces_the_first(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        [, $token] = ApiToken::issue($host);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/cover', [
                'image' => UploadedFile::fake()->image('one.jpg', 1200, 500),
            ])
            ->assertOk();

        $first = $event->fresh()->cover;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/cover', [
                'image' => UploadedFile::fake()->image('two.jpg', 1200, 500),
            ])
            ->assertOk();

        $this->assertNotSame($first, $event->fresh()->cover);
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $host = User::factory()->create();
        $event = $this->event($host);
        [, $token] = ApiToken::issue($host);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/events/'.$event->id.'/cover', [
                'image' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
            ])
            ->assertStatus(422);
    }
}
