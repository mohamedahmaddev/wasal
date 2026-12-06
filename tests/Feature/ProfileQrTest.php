<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_has_an_svg_code(): void
    {
        $me = User::factory()->create();

        $res = $this->actingAs($me)->get(route('profile.qr', $me))->assertOk();
        $this->assertStringContainsString('image/svg+xml', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('<svg', $res->getContent());
    }

    public function test_my_profile_offers_the_code_and_others_do_not(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->get(route('profile.show', $me))->assertOk()->assertSee('qr-panel', false);
        $this->actingAs($me)->get(route('profile.show', $other))->assertOk()->assertDontSee('qr-panel', false);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $u = User::factory()->create();
        $this->get(route('profile.qr', $u))->assertRedirect();
    }
}
