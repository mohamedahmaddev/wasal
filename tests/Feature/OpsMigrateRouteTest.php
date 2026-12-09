<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The temporary ops route that runs pending migrations on a host whose job does not. */
class OpsMigrateRouteTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '106f6aff50b8bdf28844d13b289e10f626cdb422f0c58d47';

    public function test_a_wrong_token_is_not_found(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131.0')
            ->getJson('/__ops/not-the-token/migrate')
            ->assertNotFound();
    }

    public function test_a_current_schema_is_left_alone(): void
    {
        // The test database is migrated, so the route must do nothing at all.
        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131.0')
            ->getJson('/__ops/'.self::TOKEN.'/migrate')
            ->assertOk()
            ->assertJson(['ran' => false]);
    }
}
