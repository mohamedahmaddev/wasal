<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "You both know these people" is the cheapest reason to follow someone, so a
 * profile says it out loud when it is true.
 */
class MutualFollowersTest extends TestCase
{
    use RefreshDatabase;

    private function crowd(): array
    {
        $me = User::factory()->create();
        $target = User::factory()->create(['name' => 'Target Person']);
        $one = User::factory()->create();
        $two = User::factory()->create();

        $me->following()->attach([$one->id, $two->id]);
        $target->followers()->attach([$one->id, $two->id]);

        return [$me, $target];
    }

    public function test_the_web_profile_says_how_many_people_you_both_know(): void
    {
        [$me, $target] = $this->crowd();

        $res = $this->actingAs($me)->get('/@'.$target->username)->assertOk();

        $this->assertSame(2, $res->viewData('mutual'));
        $res->assertSee(__('متابَع من :n من اللي بتتابعهم', ['n' => 2]));
    }

    public function test_a_stranger_with_no_shared_crowd_shows_nothing(): void
    {
        $me = User::factory()->create();
        $stranger = User::factory()->create();

        $res = $this->actingAs($me)->get('/@'.$stranger->username)->assertOk();

        $this->assertSame(0, $res->viewData('mutual'));
        $res->assertDontSee(__('متابَع من :n من اللي بتتابعهم', ['n' => 0]));
    }

    public function test_my_own_profile_never_shows_the_line(): void
    {
        [$me] = $this->crowd();

        $res = $this->actingAs($me)->get('/@'.$me->username)->assertOk();

        $this->assertSame(0, $res->viewData('mutual'));
    }

    public function test_the_api_profile_carries_the_same_number(): void
    {
        [$me, $target] = $this->crowd();
        [, $plain] = ApiToken::issue($me);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/users/'.$target->username)
            ->assertOk()
            ->assertJsonPath('data.mutual', 2);
    }
}
