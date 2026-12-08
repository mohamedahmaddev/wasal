<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The feed opens on the order you last picked. */
class FeedSortMemoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_picking_a_sort_is_remembered_in_a_cookie(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/?sort=latest')
            ->assertOk()
            ->assertViewHas('sort', 'latest')
            ->assertCookie('feed_sort', 'latest');
    }

    public function test_the_next_visit_uses_the_saved_sort(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withCookie('feed_sort', 'latest')->get('/')
            ->assertOk()
            ->assertViewHas('sort', 'latest');
    }

    public function test_without_a_saved_sort_the_feed_stays_ranked(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertViewHas('sort', 'top')
            ->assertCookie('feed_sort', 'top');
    }
}
