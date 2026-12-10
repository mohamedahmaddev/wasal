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

    public function test_the_settings_switch_turns_the_account_private(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post('/settings/private', ['private' => '1'])->assertRedirect();

        $this->assertTrue($me->fresh()->is_private);

        $this->actingAs($me)->post('/settings/private', ['private' => '0'])->assertRedirect();

        $this->assertFalse($me->fresh()->is_private);
    }

    public function test_the_owner_answers_from_the_requests_page(): void
    {
        $asker = User::factory()->create(['name' => 'سالي']);
        $owner = User::factory()->create(['is_private' => true]);
        $interactions = app(InteractionService::class);
        $interactions->toggleFollow($asker, $owner);

        $this->actingAs($owner)->get('/follow-requests')->assertOk()->assertSee('سالي');

        $this->actingAs($owner)->post('/follow-requests/'.$asker->id.'/accept')->assertRedirect();

        $this->assertTrue($asker->fresh()->isFollowing($owner));
        $this->assertSame(0, $owner->followRequests()->count());
        $this->actingAs($owner)->get('/follow-requests')->assertOk()
            ->assertSee(__('مفيش طلبات متابعة دلوقتي.'));
    }

    public function test_a_declined_request_disappears_from_the_page(): void
    {
        $asker = User::factory()->create(['name' => 'حسن']);
        $owner = User::factory()->create(['is_private' => true]);
        app(InteractionService::class)->toggleFollow($asker, $owner);

        $this->actingAs($owner)->post('/follow-requests/'.$asker->id.'/reject')->assertRedirect();

        $this->assertFalse($asker->fresh()->isFollowing($owner));
        $this->assertSame(0, $owner->followRequests()->count());
        $this->actingAs($owner)->get('/follow-requests')->assertOk()
            ->assertSee(__('مفيش طلبات متابعة دلوقتي.'));
    }

    public function test_the_owner_hears_about_a_request_and_the_asker_hears_back(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['is_private' => true]);
        $interactions = app(InteractionService::class);

        $interactions->toggleFollow($me, $owner);
        $this->assertSame(1, $owner->fresh()->notifications()->count());
        $this->assertSame(0, $me->fresh()->notifications()->count());

        $interactions->acceptFollowRequest($owner, $me);
        $this->assertSame(1, $me->fresh()->notifications()->count());
    }
}
