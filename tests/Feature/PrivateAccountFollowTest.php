<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Following a private account asks first; following a public one goes straight through. */
class PrivateAccountFollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_public_account_is_followed_straight_away(): void
    {
        $me = User::factory()->create();
        $them = User::factory()->create();

        $state = app(InteractionService::class)->toggleFollow($me, $them);

        $this->assertSame('following', $state);
        $this->assertTrue($me->fresh()->isFollowing($them));
        $this->assertSame(1, $them->followers()->count());

        // Asking again takes the follow back.
        $this->assertSame('none', app(InteractionService::class)->toggleFollow($me, $them));
        $this->assertFalse($me->fresh()->isFollowing($them));
    }

    public function test_a_private_account_gets_a_request_instead_of_a_follow(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['is_private' => true]);

        $state = app(InteractionService::class)->toggleFollow($me, $owner);

        $this->assertSame('requested', $state);
        $this->assertFalse($me->fresh()->isFollowing($owner));
        $this->assertSame(0, $owner->followers()->count());
        $this->assertSame(1, $owner->followRequests()->count());

        // Tapping again cancels the pending request.
        $this->assertSame('none', app(InteractionService::class)->toggleFollow($me, $owner));
        $this->assertSame(0, $owner->followRequests()->count());
    }

    public function test_the_owner_lets_a_request_in(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['is_private' => true]);
        $interactions = app(InteractionService::class);
        $interactions->toggleFollow($me, $owner);

        $this->assertTrue($interactions->acceptFollowRequest($owner, $me));

        $this->assertTrue($me->fresh()->isFollowing($owner));
        $this->assertSame(0, $owner->followRequests()->count());
        $this->assertSame(1, $owner->followers()->count());
        // Accepting twice does nothing the second time.
        $this->assertFalse($interactions->acceptFollowRequest($owner, $me));
    }

    public function test_the_owner_turns_a_request_down(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['is_private' => true]);
        $interactions = app(InteractionService::class);
        $interactions->toggleFollow($me, $owner);

        $this->assertTrue($interactions->rejectFollowRequest($owner, $me));

        $this->assertFalse($me->fresh()->isFollowing($owner));
        $this->assertSame(0, $owner->followRequests()->count());
        $this->assertFalse($interactions->rejectFollowRequest($owner, $me));
    }

    public function test_the_web_button_reports_a_pending_request(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['is_private' => true]);

        $this->actingAs($me)
            ->postJson('/users/'.$owner->id.'/follow')
            ->assertOk()
            ->assertJson(['following' => false, 'requested' => true, 'state' => 'requested']);
    }

    public function test_the_api_reports_a_pending_request(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['is_private' => true]);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/users/'.$owner->username.'/follow')
            ->assertOk()
            ->assertJson(['following' => false, 'requested' => true, 'state' => 'requested']);
    }
}
