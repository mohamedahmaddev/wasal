<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The page that says whether this deploy's migrations actually ran. */
class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_migrated_database_is_healthy(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131.0')
            ->getJson('/health')
            ->assertOk()
            ->assertJson(['ok' => true, 'pending' => 0]);
    }
}
