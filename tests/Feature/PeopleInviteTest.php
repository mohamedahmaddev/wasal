<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A new account usually finds nobody it knows, so the people directory now
 * carries a one-tap invite.
 */
class PeopleInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_people_page_offers_a_whatsapp_invite_with_your_link(): void
    {
        $me = User::factory()->create(['username' => 'maryam']);

        $res = $this->actingAs($me)->get('/people')->assertOk();

        $res->assertSee('https://wa.me/?text=', false);
        $res->assertSee(route('profile.show', $me), false);
        $res->assertSee('مفيش أصحابك هنا؟', false);
    }

    public function test_the_invite_link_points_at_your_own_profile(): void
    {
        $me = User::factory()->create(['username' => 'maryam']);
        $other = User::factory()->create(['username' => 'sara']);

        $html = $this->actingAs($me)->get('/people')->getContent();
        $encoded = rawurlencode(route('profile.show', $me));

        $this->assertStringContainsString($encoded, $html);
        $this->assertStringNotContainsString(rawurlencode(route('profile.show', $other)), $html);
    }
}
