<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A brand new account has no photo and no bio, so everyone else sees a blank
 * profile. The owner gets a nudge on his own profile, and only there.
 */
class ProfileNudgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_sees_the_nudge_when_the_profile_is_empty(): void
    {
        $me = User::factory()->create(['bio' => null, 'avatar' => null]);

        $this->actingAs($me)
            ->get('/@'.$me->username)
            ->assertOk()
            ->assertSee('خلّي بروفايلك يبان أحسن');
    }

    public function test_a_filled_profile_does_not_show_the_nudge(): void
    {
        $me = User::factory()->create(['bio' => 'بحب القهوة والكورة', 'avatar' => 'avatars/me.jpg']);

        $this->actingAs($me)
            ->get('/@'.$me->username)
            ->assertOk()
            ->assertDontSee('خلّي بروفايلك يبان أحسن');
    }

    public function test_someone_elses_profile_never_shows_the_nudge(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['bio' => null, 'avatar' => null]);

        $this->actingAs($me)
            ->get('/@'.$other->username)
            ->assertOk()
            ->assertDontSee('خلّي بروفايلك يبان أحسن');
    }
}
