<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagePostNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function page(User $owner): Page
    {
        return Page::create(['name' => 'News', 'slug' => 'news', 'category' => 'general', 'owner_id' => $owner->id]);
    }

    public function test_followers_hear_about_a_new_page_post_once(): void
    {
        $owner = User::factory()->create();
        $follower = User::factory()->create();
        $page = $this->page($owner);
        $page->followers()->attach($follower->id);

        $this->actingAs($owner)->post('/pages/news/posts', ['body' => 'خبر جديد'])->assertRedirect();

        $this->assertSame(1, $follower->fresh()->notifications()->count());
        // The owner wrote it: no notification for them.
        $this->assertSame(0, $owner->fresh()->notifications()->count());
    }

    public function test_someone_who_does_not_follow_the_page_hears_nothing(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->page($owner);

        $this->actingAs($owner)->post('/pages/news/posts', ['body' => 'خبر'])->assertRedirect();

        $this->assertSame(0, $stranger->fresh()->notifications()->count());
    }

    public function test_only_the_owner_can_post_on_the_page(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $page = $this->page($owner);
        $page->followers()->attach($other->id);

        $this->actingAs($other)->post('/pages/news/posts', ['body' => 'مش من حقي'])->assertForbidden();

        $this->assertSame(0, $other->fresh()->notifications()->count());
    }
}
