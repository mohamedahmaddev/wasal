<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sharing a profile is the cheapest way for someone to pull a friend in, so the
 * profile header carries a share button. The app download page must also stop
 * claiming the app rings when it is closed: it has no push notifications yet.
 */
class ProfileShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_someone_elses_profile_can_be_shared(): void
    {
        $me = User::factory()->create(['username' => 'maryam']);
        $other = User::factory()->create(['username' => 'sara']);

        $res = $this->actingAs($me)->get(route('profile.show', $other))->assertOk();

        $res->assertSee('data-share-url="'.route('profile.show', $other).'"', false);
        $res->assertSee('شارك البروفايل', false);
    }

    public function test_your_own_profile_can_be_shared(): void
    {
        $me = User::factory()->create(['username' => 'maryam']);

        $res = $this->actingAs($me)->get(route('profile.show', $me))->assertOk();

        $res->assertSee('data-share-url="'.route('profile.show', $me).'"', false);
    }

    public function test_the_app_page_does_not_claim_the_app_rings_when_it_is_closed(): void
    {
        $res = $this->get('/mobile')->assertOk();

        $res->assertDontSee('بيرن عليك', false);
        $res->assertSee('الإشعارات بتظهرلك جوه التطبيق', false);
        $res->assertDontSee('إشعارات على الموبايل', false);
    }
}
