<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Only a throwaway account with nothing on it gets removed, and a throwaway
 * account's activity never reaches a real person's bell.
 */
class TestAccountsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_report_lists_test_accounts_and_deletes_nothing(): void
    {
        $test = User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);
        User::factory()->create(['username' => 'sara_ahmed', 'email' => 'sara@gmail.com']);

        $this->artisan('wasal:test-accounts')
            ->expectsOutputToContain('Nothing deleted')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['id' => $test->id]);
    }

    public function test_purge_removes_a_clean_test_account(): void
    {
        $test = User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);

        $this->artisan('wasal:test-accounts', ['--purge' => true])->assertSuccessful();

        $row = User::find($test->id);
        $this->assertNotNull($row);
        $this->assertSame('deleted_'.$test->id, $row->username);
    }

    public function test_purge_keeps_an_account_that_has_a_post(): void
    {
        $test = User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);
        Post::create(['user_id' => $test->id, 'body' => 'حاجة']);

        $this->artisan('wasal:test-accounts', ['--purge' => true])->assertSuccessful();

        $this->assertSame('chatemptyzyz5s', User::find($test->id)?->username);
    }

    public function test_purge_keeps_an_account_someone_follows(): void
    {
        $test = User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);
        $real = User::factory()->create(['email' => 'real@gmail.com']);
        app(InteractionService::class)->toggleFollow($real, $test);

        $this->artisan('wasal:test-accounts', ['--purge' => true])->assertSuccessful();

        $this->assertSame('chatemptyzyz5s', User::find($test->id)?->username);
    }

    public function test_purge_keeps_an_account_that_has_messages(): void
    {
        $test = User::factory()->create(['username' => 'chatemptyzyz5s', 'email' => 'chatemptyzyz5s@example.com']);
        $real = User::factory()->create(['email' => 'real@gmail.com']);

        Message::create(['sender_id' => $test->id, 'receiver_id' => $real->id, 'body' => 'هاي', 'kind' => 'text']);

        $this->artisan('wasal:test-accounts', ['--purge' => true])->assertSuccessful();

        $this->assertSame('chatemptyzyz5s', User::find($test->id)?->username);
    }

    public function test_purge_clears_bell_entries_that_came_from_a_test_account(): void
    {
        $real = User::factory()->create(['email' => 'real@gmail.com']);
        $test = User::factory()->create(['username' => 'sara_test', 'email' => 'sara_test@example.com']);

        // An old entry, written before the guard existed.
        $real->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => \App\Notifications\SocialActivity::class,
            'data' => ['message' => 'سارة تجربة بدأ يتابعك', 'url' => '/@sara_test', 'kind' => 'follow', 'actor_id' => $test->id],
            'read_at' => null,
        ]);

        $this->artisan('wasal:test-accounts', ['--purge' => true])->assertSuccessful();

        $this->assertSame(0, $real->fresh()->notifications()->count());
    }

    public function test_inspect_forgets_an_entry_that_points_at_a_dead_handle(): void
    {
        $real = User::factory()->create(['username' => 'mohamed', 'email' => 'mo@gmail.com']);

        foreach (['/@peopsujxh', '/@sara_ahmed'] as $i => $url) {
            $real->notifications()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => \App\Notifications\SocialActivity::class,
                'data' => ['message' => 'مريم تجربة بدأ يتابعك', 'url' => $url, 'kind' => 'follow'],
                'read_at' => null,
            ]);
        }

        $this->artisan('wasal:test-accounts', ['--inspect' => 'mohamed', '--forget-url' => ['/@peopsujxh']])
            ->assertSuccessful();

        $this->assertSame(1, $real->fresh()->notifications()->count());
        $this->assertSame('/@sara_ahmed', $real->fresh()->notifications()->first()->data['url']);
    }

    public function test_a_test_account_following_someone_writes_no_notification(): void
    {
        $real = User::factory()->create(['email' => 'real@gmail.com']);
        $test = User::factory()->create(['username' => 'sara_test', 'email' => 'sara_test@example.com']);

        app(InteractionService::class)->toggleFollow($test, $real);

        $this->assertSame(0, $real->fresh()->notifications()->count());
    }

    public function test_a_real_follower_still_gets_through(): void
    {
        $real = User::factory()->create(['email' => 'real@gmail.com']);
        $other = User::factory()->create(['username' => 'sara_ahmed', 'email' => 'sara@gmail.com']);

        app(InteractionService::class)->toggleFollow($other, $real);

        $this->assertSame(1, $real->fresh()->notifications()->count());
    }
}
