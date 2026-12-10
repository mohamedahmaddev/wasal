<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SocialActivity;
use App\Services\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A bell entry keeps pointing at the right person after a rename, and stops
 * pointing at a dead page when the account is gone.
 */
class NotificationDeepLinkTest extends TestCase
{
    use RefreshDatabase;

    private function followNotification(User $owner, User $actor): SocialActivity
    {
        app(InteractionService::class)->toggleFollow($actor, $owner);

        $row = $owner->fresh()->notifications()->first();
        $this->assertNotNull($row, 'the follow should have written a bell entry');

        return new SocialActivity(
            message: (string) $row->data['message'],
            url: (string) $row->data['url'],
            kind: $row->data['kind'] ?? null,
            actorId: $row->data['actor_id'] ?? null,
            linkUserId: $row->data['link_user_id'] ?? null,
        );
    }

    public function test_a_follow_notification_stores_the_actor_id_not_just_a_handle(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create(['username' => 'sara_test']);

        $this->followNotification($owner, $actor);

        $row = $owner->fresh()->notifications()->first();
        $this->assertSame($actor->id, $row->data['link_user_id']);
    }

    public function test_opening_a_follow_notification_follows_the_new_handle(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create(['username' => 'sara_test']);
        $this->followNotification($owner, $actor);

        $actor->forceFill(['username' => 'sara_renamed'])->save();

        $row = $owner->fresh()->notifications()->first();
        $this->actingAs($owner)
            ->get(route('notifications.open', $row->id))
            ->assertRedirect('/@sara_renamed');
    }

    public function test_the_api_inbox_returns_the_current_handle(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create(['username' => 'sara_test']);
        $this->followNotification($owner, $actor);

        $actor->forceFill(['username' => 'sara_renamed'])->save();

        [, $token] = \App\Models\ApiToken::issue($owner);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $urls = collect($response->json('data') ?? [])->pluck('url')->filter()->all();

        $this->assertNotEmpty($urls);
        $this->assertContains('/@sara_renamed', $urls);
    }

    public function test_a_notification_from_a_deleted_account_sends_the_reader_to_the_bell(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create(['username' => 'sara_test']);
        $this->followNotification($owner, $actor);

        $actor->delete();

        $row = $owner->fresh()->notifications()->first();
        $this->actingAs($owner)
            ->get(route('notifications.open', $row->id))
            ->assertRedirect(route('notifications'));
    }

    public function test_an_older_entry_with_only_a_stored_url_still_opens(): void
    {
        $owner = User::factory()->create();

        $owner->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => SocialActivity::class,
            'data' => ['message' => 'قديم', 'url' => '/@someone', 'kind' => 'like'],
            'read_at' => null,
        ]);

        $row = $owner->fresh()->notifications()->first();
        $this->actingAs($owner)
            ->get(route('notifications.open', $row->id))
            ->assertRedirect('/@someone');
    }
}
