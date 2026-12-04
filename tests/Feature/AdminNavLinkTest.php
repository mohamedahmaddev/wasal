<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_the_link_in_desktop_nav_mobile_tabbar_and_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $html = $this->actingAs($admin)->get(route('feed'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, route('admin.dashboard')), 'desktop pill + mobile tabbar');
        $this->assertStringContainsString('data-admin-link', $html);
        $this->actingAs($admin)->get(route('settings.index'))->assertOk()->assertSee('data-admin-link', false);
    }

    public function test_regular_user_never_sees_it(): void
    {
        $me = User::factory()->create(['is_admin' => false]);
        $this->actingAs($me)->get(route('feed'))->assertOk()->assertDontSee(route('admin.dashboard'), false);
        $this->actingAs($me)->get(route('settings.index'))->assertOk()->assertDontSee('data-admin-link', false);
    }
}
