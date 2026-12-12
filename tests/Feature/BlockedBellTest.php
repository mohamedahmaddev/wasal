<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A blocked person's bell entry must vanish, and asking for that must not take
 * the page down. Postgres compared the stored actor id (text) to a number here,
 * so a single block broke every signed-in page.
 */
class BlockedBellTest extends TestCase
{
    use RefreshDatabase;

    private function bellFor(User $owner, User $actor, string $message): void
    {
        $owner->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => SocialActivity::class,
            'data' => ['message' => $message, 'url' => '/@'.$actor->username, 'kind' => 'like', 'actor_id' => $actor->id],
            'read_at' => null,
        ]);
    }

    public function test_blocking_someone_leaves_the_pages_working_and_their_notice_hidden(): void
    {
        $me = User::factory()->create();
        $gone = User::factory()->create(['name' => 'محجوب']);
        $friend = User::factory()->create(['name' => 'صاحب']);

        $this->bellFor($me, $gone, 'رسالة من المحجوب');
        $this->bellFor($me, $friend, 'رسالة من الصاحب');
        $me->blockedUsers()->attach($gone->id);

        foreach (['/', '/notifications', '/people', '/chat'] as $url) {
            $this->actingAs($me)->get($url)->assertOk();
        }

        $page = $this->actingAs($me)->get('/notifications')->assertOk();
        $page->assertSee('رسالة من الصاحب');
        $page->assertDontSee('رسالة من المحجوب');
    }
}
