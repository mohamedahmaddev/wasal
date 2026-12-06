<?php

namespace Tests\Feature;

use App\Support\IceServers;
use Tests\TestCase;

/** What the browser and the app are told to use to find the other side. */
class IceServersTest extends TestCase
{
    public function test_only_stun_is_offered_when_no_relay_is_configured(): void
    {
        config(['services.ice.turn_urls' => '', 'services.ice.turn_username' => '', 'services.ice.turn_credential' => '']);

        $servers = IceServers::all();

        $this->assertCount(1, $servers);
        $this->assertArrayHasKey('urls', $servers[0]);
        $this->assertArrayNotHasKey('username', $servers[0]);
        $this->assertStringStartsWith('stun:', $servers[0]['urls'][0]);
    }

    public function test_a_configured_relay_is_offered_with_its_credentials(): void
    {
        config([
            'services.ice.turn_urls' => 'turn:relay.example:3478,turn:relay.example:443?transport=tcp',
            'services.ice.turn_username' => 'user1',
            'services.ice.turn_credential' => 'secret1',
        ]);

        $servers = IceServers::all();

        $this->assertCount(2, $servers);
        $this->assertSame('turn:relay.example:3478', $servers[1]['urls'][0]);
        $this->assertSame('user1', $servers[1]['username']);
        $this->assertSame('secret1', $servers[1]['credential']);
    }

    public function test_the_live_endpoint_never_leaks_a_relay_without_credentials(): void
    {
        config(['services.ice.turn_urls' => 'turn:relay.example:3478', 'services.ice.turn_username' => '', 'services.ice.turn_credential' => '']);

        $servers = IceServers::all();

        $this->assertSame([], $servers[1]['username'] ?? []);
    }
}
