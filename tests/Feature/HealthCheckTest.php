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

    public function test_a_deploy_ahead_of_its_database_says_so(): void
    {
        // A migration file that the test database has never run: exactly the
        // state the host was in this morning while the site kept serving.
        $path = database_path('migrations/2099_01_01_000000_pending_example.php');
        file_put_contents($path, "<?php\n\nreturn new class {\n    public function up(): void {}\n};\n");

        try {
            $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131.0')
                ->getJson('/health')
                ->assertStatus(503)
                ->assertJson(['ok' => false, 'pending' => 1]);
        } finally {
            @unlink($path);
        }

        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131.0')
            ->getJson('/health')
            ->assertOk();
    }
}
