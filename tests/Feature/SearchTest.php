<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_a_group_by_name(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'مطعم الشرق', 'slug' => 'sharq', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($me)->get('/search?q='.urlencode('الشرق'))
            ->assertOk()
            ->assertSee('مطعم الشرق')
            ->assertSee(__('جروبات'));
    }

    public function test_search_finds_a_private_group_too(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'جروب مقفول', 'slug' => 'shut-search', 'privacy' => 'private', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($me)->get('/search?q='.urlencode('مقفول'))
            ->assertOk()
            ->assertSee('جروب مقفول')
            ->assertSee(__('جروب مقفول'));
    }

    public function test_search_finds_a_page_by_name(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        Page::create(['name' => 'وصال نيوز', 'slug' => 'wasal-news', 'owner_id' => $owner->id]);

        $this->actingAs($me)->get('/search?q='.urlencode('نيوز'))
            ->assertOk()
            ->assertSee('وصال نيوز')
            ->assertSee(__('صفحات'));
    }

    public function test_search_says_nothing_found_when_all_sections_are_empty(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/search?q='.urlencode('zzz-not-here'))
            ->assertOk()
            ->assertSee(__('مفيش نتائج لـ'));
    }
    public function test_the_search_page_leaves_room_for_recent_searches(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/search')->assertOk()
            ->assertSee('id="recent-searches"', false)
            ->assertSee('wasal_recent_searches', false);
    }

}
