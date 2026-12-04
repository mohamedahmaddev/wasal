<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_can_create_a_page_and_follows_it(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post('/pages', [
            'name' => 'Wasal',
            'category' => 'brand',
            'about' => 'منصة عربية',
        ])->assertRedirect();

        $page = Page::firstOrFail();

        $this->assertSame($me->id, $page->owner_id);
        $this->assertSame('brand', $page->category);
        $this->assertTrue($page->isFollowedBy($me));
        $this->assertNotEmpty($page->slug);
    }

    public function test_an_unknown_category_is_refused(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post('/pages', ['name' => 'Nope', 'category' => 'hacker'])
            ->assertSessionHasErrors('category');

        $this->assertSame(0, Page::count());
    }

    public function test_the_follow_button_toggles_and_answers_json(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $page = Page::create(['name' => 'Shop', 'slug' => 'shop', 'category' => 'business', 'owner_id' => $owner->id]);

        $this->actingAs($other)->postJson('/pages/shop/follow')
            ->assertOk()
            ->assertJson(['following' => true, 'count' => 1]);

        $this->assertTrue($page->isFollowedBy($other));

        $this->actingAs($other)->postJson('/pages/shop/follow')
            ->assertOk()
            ->assertJson(['following' => false, 'count' => 0]);

        $this->assertFalse($page->isFollowedBy($other));
    }

    public function test_the_follow_button_still_works_without_javascript(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        Page::create(['name' => 'Shop', 'slug' => 'shop', 'category' => 'business', 'owner_id' => $owner->id]);

        $this->actingAs($other)->post('/pages/shop/follow')->assertRedirect();
        $this->assertDatabaseHas('page_followers', ['user_id' => $other->id]);
    }

    public function test_only_the_owner_can_post_on_a_page(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $page = Page::create(['name' => 'Mine', 'slug' => 'mine', 'category' => 'general', 'owner_id' => $owner->id]);

        $this->actingAs($other)->post('/pages/mine/posts', ['body' => 'hi'])->assertForbidden();

        $this->actingAs($owner)->post('/pages/mine/posts', ['body' => 'hi'])->assertRedirect();

        $post = Post::firstOrFail();
        $this->assertSame($page->id, $post->page_id);
    }

    public function test_two_pages_with_the_same_name_get_different_slugs(): void
    {
        $me = User::factory()->create();

        foreach ([1, 2] as $ignored) {
            $this->actingAs($me)->post('/pages', ['name' => 'Same Name', 'category' => 'general'])->assertRedirect();
        }

        $this->assertSame(2, Page::distinct()->count('slug'));
    }

    public function test_the_owner_can_change_and_delete_the_page(): void
    {
        $owner = User::factory()->create();
        $page = Page::create(['name' => 'Mine', 'slug' => 'mine', 'category' => 'general', 'owner_id' => $owner->id]);
        Post::create(['user_id' => $owner->id, 'page_id' => $page->id, 'body' => 'on the page']);

        $this->actingAs($owner)->put('/pages/mine', [
            'name' => 'Mine Two',
            'category' => 'business',
            'about' => 'about us',
        ])->assertRedirect('/pages/mine');

        $this->assertSame('Mine Two', $page->fresh()->name);

        $this->actingAs($owner)->delete('/pages/mine')->assertRedirect('/pages');

        $this->assertSame(0, Page::count());
        $this->assertSame(0, Post::count());
    }

    public function test_someone_else_cannot_change_the_page(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Page::create(['name' => 'Mine', 'slug' => 'mine', 'category' => 'general', 'owner_id' => $owner->id]);

        $this->actingAs($other)->put('/pages/mine', ['name' => 'Stolen', 'category' => 'general'])->assertForbidden();
        $this->actingAs($other)->delete('/pages/mine')->assertForbidden();

        $this->assertSame('Mine', Page::find(1)->name);
    }
}
