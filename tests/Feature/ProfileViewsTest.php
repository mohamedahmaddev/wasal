<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ProfileView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Opening someone's profile is something they get to see, once a day each. */
class ProfileViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_someone_elses_profile_is_noted(): void
    {
        $owner = User::factory()->create(['username' => 'visited_me']);
        $guest = User::factory()->create(['username' => 'came_by']);

        $this->actingAs($guest)->get(route('profile.show', $owner))->assertOk();

        $this->assertSame(1, ProfileView::count());
        $this->assertSame($guest->id, ProfileView::first()->viewer_id);
        $this->assertSame($owner->id, ProfileView::first()->viewed_id);
    }

    public function test_coming_back_the_same_day_is_one_visit(): void
    {
        $owner = User::factory()->create(['username' => 'visited_twice']);
        $guest = User::factory()->create(['username' => 'came_twice']);

        $this->actingAs($guest)->get(route('profile.show', $owner));
        $this->actingAs($guest)->get(route('profile.show', $owner));

        $this->assertSame(1, ProfileView::count());
    }

    public function test_looking_at_my_own_profile_is_not_a_visit(): void
    {
        $me = User::factory()->create(['username' => 'self_look']);

        $this->actingAs($me)->get(route('profile.show', $me))->assertOk();

        $this->assertSame(0, ProfileView::count());
    }

    public function test_a_guest_leaves_no_visit(): void
    {
        $owner = User::factory()->create(['username' => 'visited_by_nobody']);

        $this->get(route('profile.show', $owner))->assertOk();

        $this->assertSame(0, ProfileView::count());
    }

    public function test_the_owner_sees_who_came_by(): void
    {
        $owner = User::factory()->create(['username' => 'visitors_owner']);
        $visitor = User::factory()->create(['username' => 'visitor_one', 'name' => 'زائر أول']);

        $this->actingAs($visitor)->get(route('profile.show', $owner));

        $this->actingAs($owner)->get(route('profile.show', $owner))
            ->assertOk()
            ->assertSee('مين زار بروفايلك');

        $this->actingAs($owner)->get(route('profile.visitors', $owner))
            ->assertOk()
            ->assertSee('زائر أول');
    }

    public function test_nobody_else_can_read_my_visitors(): void
    {
        $owner = User::factory()->create(['username' => 'private_visitors']);
        $other = User::factory()->create(['username' => 'nosy_one']);

        $this->actingAs($other)->get(route('profile.visitors', $owner))->assertForbidden();
    }

    public function test_the_app_gets_my_visitors(): void
    {
        $owner = User::factory()->create(['username' => 'api_visitors_owner']);
        $visitor = User::factory()->create(['username' => 'api_visitor']);

        $this->actingAs($visitor)->get(route('profile.show', $owner));

        [, $plain] = ApiToken::issue($owner);

        $this->getJson('/api/v1/visitors', ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.user.username', 'api_visitor')
            ->assertJsonStructure(['data' => [['user', 'seen_at']]]);
    }

    public function test_a_blocked_visitor_disappears_from_the_list_and_the_count(): void
    {
        $owner = User::factory()->create(['username' => 'visitors_owner']);
        $guest = User::factory()->create(['username' => 'visitors_guest']);
        $stranger = User::factory()->create(['username' => 'visitors_stranger']);

        ProfileView::record($guest, $owner);
        ProfileView::record($stranger, $owner);
        $owner->blockedUsers()->attach($guest->id);

        $this->assertSame(1, ProfileView::countFor($owner));
        $this->assertSame(
            [$stranger->id],
            ProfileView::recentFor($owner)->pluck('viewer_id')->all(),
        );

        [, $token] = ApiToken::issue($owner);
        $body = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/visitors')
            ->assertOk()
            ->json();

        $this->assertSame(1, $body['count']);
        $this->assertSame('visitors_stranger', $body['data'][0]['user']['username']);
    }
}
