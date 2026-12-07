<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel's env() reads $_ENV/$_SERVER, not putenv, so putenv alone
        // left the seeder reading the machine's own environment.
        $this->setEnv([
            'ADMIN_EMAIL' => 'mohamed.ahmad.dev@gmail.com',
            'ADMIN_USERNAME' => 'mohamed',
            'ADMIN_NAME' => 'Mohamed Ahmad',
            'ADMIN_PASSWORD' => 'secret-from-env',
            'DEMO_CONTENT' => 'true',
        ]);
    }

    protected function tearDown(): void
    {
        $this->setEnv([
            'ADMIN_EMAIL' => null,
            'ADMIN_USERNAME' => null,
            'ADMIN_NAME' => null,
            'ADMIN_PASSWORD' => null,
            'DEMO_CONTENT' => null,
        ]);

        parent::tearDown();
    }

    private function setEnv(array $values): void
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);

                continue;
            }

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("$key=$value");
        }
    }

    public function test_it_recreates_the_admin_with_the_password_from_the_environment(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::firstWhere('email', 'mohamed.ahmad.dev@gmail.com');

        $this->assertNotNull($admin);
        $this->assertSame('mohamed', $admin->username);
        $this->assertSame('Mohamed Ahmad', $admin->name);
        $this->assertTrue((bool) $admin->is_admin);
        $this->assertTrue(Hash::check('secret-from-env', $admin->password));
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $users = User::count();
        $posts = Post::count();
        $admin = User::firstWhere('email', 'mohamed.ahmad.dev@gmail.com');
        $firstPassword = $admin->password;

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($users, User::count());
        $this->assertSame($posts, Post::count());
        $this->assertSame(1, User::where('email', 'mohamed.ahmad.dev@gmail.com')->count());
        $this->assertSame($firstPassword, $admin->fresh()->password);
    }

    public function test_it_takes_over_an_existing_account_with_the_same_username(): void
    {
        User::factory()->create(['username' => 'mohamed', 'email' => 'old-address@wasal.test']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::where('username', 'mohamed')->count());
        $this->assertSame('mohamed.ahmad.dev@gmail.com', User::firstWhere('username', 'mohamed')->email);
    }

    public function test_demo_content_can_be_switched_off(): void
    {
        $this->setEnv(['DEMO_CONTENT' => 'false']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertSame(0, Post::count());
    }

    public function test_demo_accounts_cannot_be_logged_into_with_a_known_password(): void
    {
        $this->seed(DatabaseSeeder::class);

        $demo = User::firstWhere('email', 'sara@wasal.test');

        $this->assertNotNull($demo);
        $this->assertFalse(Hash::check('password', $demo->password));
    }
}
