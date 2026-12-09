<?php

namespace Tests\Feature;

use App\Models\ProfileView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A visit is counted once a day, and a second visit must not blow up. */
class ProfileViewOnceADayTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_same_profile_twice_in_one_day_is_fine(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();

        $this->actingAs($me)->get('/@'.$owner->username)->assertOk();
        $this->actingAs($me)->get('/@'.$owner->username)->assertOk();

        $this->assertSame(1, ProfileView::where('viewed_id', $owner->id)->count());
    }

    public function test_the_second_visit_still_counts_in_the_visitors_list(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();

        $this->actingAs($me)->get('/@'.$owner->username)->assertOk();
        $this->actingAs($me)->get('/@'.$owner->username)->assertOk();

        $this->assertSame(1, ProfileView::countFor($owner));
    }
}
