<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GroupPageCoverTest extends TestCase
{
    use RefreshDatabase;

    private function group(User $owner): Group
    {
        $group = Group::create(['name' => 'Crew', 'slug' => 'crew', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        return $group;
    }

    public function test_the_owner_can_give_a_group_a_cover(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $this->actingAs($owner)->put('/groups/crew', [
            'name' => 'Crew',
            'privacy' => 'public',
            'cover' => UploadedFile::fake()->image('band.jpg', 900, 1600),
        ])->assertRedirect('/groups/crew');

        $cover = $group->fresh()->cover;
        $this->assertNotEmpty($cover);

        // Cropped to the 16:9 band, not the phone's tall ratio.
        $image = imagecreatefromstring(Storage::disk('public')->get($cover));
        $this->assertEqualsWithDelta(16 / 9, imagesx($image) / imagesy($image), 0.02);

        $this->actingAs($owner)->get('/groups/crew')->assertOk()->assertSee($group->fresh()->coverUrl(), false);
    }

    public function test_someone_else_cannot_change_the_group_cover(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = $this->group($owner);

        $this->actingAs($other)->put('/groups/crew', [
            'name' => 'Crew',
            'privacy' => 'public',
            'cover' => UploadedFile::fake()->image('band.jpg', 800, 400),
        ])->assertForbidden();

        $this->assertNull($group->fresh()->cover);
    }

    public function test_a_new_group_cover_replaces_the_old_one(): void
    {
        $owner = User::factory()->create();
        $group = $this->group($owner);

        $this->actingAs($owner)->put('/groups/crew', ['name' => 'Crew', 'privacy' => 'public', 'cover' => UploadedFile::fake()->image('a.jpg', 800, 400)]);
        $first = $group->fresh()->cover;

        $this->actingAs($owner)->put('/groups/crew', ['name' => 'Crew', 'privacy' => 'public', 'cover' => UploadedFile::fake()->image('b.jpg', 800, 400)]);

        $this->assertNotSame($first, $group->fresh()->cover);
    }

    public function test_a_bad_group_cover_is_refused(): void
    {
        $owner = User::factory()->create();
        $this->group($owner);

        $this->actingAs($owner)->put('/groups/crew', [
            'name' => 'Crew',
            'privacy' => 'public',
            'cover' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('cover');
    }

    public function test_the_owner_can_give_a_page_a_cover(): void
    {
        $owner = User::factory()->create();
        $page = Page::create(['name' => 'News', 'slug' => 'news', 'category' => 'general', 'owner_id' => $owner->id]);

        $this->actingAs($owner)->put('/pages/news', [
            'name' => 'News',
            'category' => 'general',
            'cover' => UploadedFile::fake()->image('band.png', 2000, 500),
        ])->assertRedirect('/pages/news');

        $this->assertNotEmpty($page->fresh()->cover);
        $this->actingAs($owner)->get('/pages/news')->assertOk()->assertSee($page->fresh()->coverUrl(), false);
    }

    public function test_someone_else_cannot_change_the_page_cover(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $page = Page::create(['name' => 'News', 'slug' => 'news', 'category' => 'general', 'owner_id' => $owner->id]);

        $this->actingAs($other)->put('/pages/news', [
            'name' => 'News',
            'category' => 'general',
            'cover' => UploadedFile::fake()->image('band.png', 800, 400),
        ])->assertForbidden();

        $this->assertNull($page->fresh()->cover);
    }
}
