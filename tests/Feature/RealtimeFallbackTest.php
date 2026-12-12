<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The live host has no socket server behind /app: Apache answers it 404, which
 * every visitor's browser was asking for on every page load. Unless a host
 * really runs Reverb, the page now leaves the socket alone and keeps to its own
 * polling, and the surface pages call is still there so nothing breaks.
 */
class RealtimeFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_socket_is_not_asked_for_when_no_server_is_behind_it(): void
    {
        config(['app.env' => 'production']);
        putenv('REALTIME_ENABLED');
        $_ENV['REALTIME_ENABLED'] = false;

        $me = User::factory()->create();

        $page = $this->actingAs($me)->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('js.pusher.com', $page, 'no socket script without a server');
        // The badge polling is the safety net and stays: it is what makes the
        // bell and the chat count right when there is no socket at all.
        $this->assertStringContainsString('setInterval(pollCounts, 8000)', $page);
    }

    public function test_a_host_that_runs_a_socket_server_still_gets_one(): void
    {
        config(['app.env' => 'production']);
        putenv('REALTIME_ENABLED=true');
        $_ENV['REALTIME_ENABLED'] = 'true';

        $me = User::factory()->create();

        $page = $this->actingAs($me)->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('js.pusher.com', $page);

        putenv('REALTIME_ENABLED');
        unset($_ENV['REALTIME_ENABLED']);
    }
}
