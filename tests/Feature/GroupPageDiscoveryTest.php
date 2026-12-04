<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupPageDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_groups_can_be_searched_by_name_and_owner(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara_ahmed']);
        $other = User::factory()->create();
        Group::create(['name' => 'مطعم الشرق', 'slug' => 'sharq', 'privacy' => 'public', 'owner_id' => $owner->id]);
        Group::create(['name' => 'حاجة تانية', 'slug' => 'other', 'privacy' => 'public', 'owner_id' => $other->id]);

        $this->actingAs($me)->get('/groups?q='.urlencode('الشرق'))
            ->assertOk()->assertSee('مطعم الشرق')->assertDontSee('حاجة تانية');

        $this->actingAs($me)->get('/groups?q='.urlencode('sara_ahmed'))
            ->assertOk()->assertSee('مطعم الشرق')->assertDontSee('حاجة تانية');
    }

    public function test_groups_can_be_sorted_by_size(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $big = Group::create(['name' => 'الكبير', 'slug' => 'big', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $big->members()->attach($owner->id, ['role' => 'owner']);
        $big->members()->attach(User::factory()->create()->id, ['role' => 'member']);
        Group::create(['name' => 'الصغير', 'slug' => 'small', 'privacy' => 'public', 'owner_id' => $owner->id]);

        $page = $this->actingAs($me)->get('/groups?sort=members')->assertOk();
        $page->assertSeeInOrder(['الكبير', 'الصغير']);
    }

    public function test_a_private_group_is_not_advertised_in_discovery(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        Group::create(['name' => 'جروب مقفول', 'slug' => 'shut', 'privacy' => 'private', 'owner_id' => $owner->id]);

        $this->actingAs($me)->get('/groups')->assertOk()->assertDontSee('جروب مقفول');
    }

    public function test_pages_can_be_filtered_by_category_and_sorted(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $brand = Page::create(['name' => 'براند قهوة', 'slug' => 'coffee', 'category' => 'brand', 'owner_id' => $owner->id]);
        $brand->followers()->attach($me->id);
        Page::create(['name' => 'صفحة تعليم', 'slug' => 'edu', 'category' => 'education', 'owner_id' => $owner->id]);

        $this->actingAs($me)->get('/pages?category=brand')
            ->assertOk()->assertSee('براند قهوة')->assertDontSee('صفحة تعليم');

        $this->actingAs($me)->get('/pages?q='.urlencode('قهوة'))
            ->assertOk()->assertSee('براند قهوة')->assertDontSee('صفحة تعليم');

        $this->actingAs($me)->get('/pages?sort=followers')->assertOk()->assertSeeInOrder(['براند قهوة', 'صفحة تعليم']);
    }

    public function test_the_group_and_page_forms_show_the_filters(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/groups')->assertOk()->assertSee('دوّر على جروب');
        $this->actingAs($me)->get('/pages')->assertOk()->assertSee('كل الأنواع');
    }
}
