<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class RemoveProfileMediaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The picture is kept, not deleted: taking it off the profile is a change
     * that can be walked back. A cover is different, and still goes for good.
     */
    public function test_avatar_can_be_removed_and_its_file_kept(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->postJson('/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 300, 300)])->assertOk();
        $this->assertNotNull($me->fresh()->avatar);
        $before = Media::count();

        $res = $this->actingAs($me)->deleteJson('/profile/avatar')->assertOk();

        $this->assertNull($me->fresh()->avatar);
        $this->assertSame($before, Media::count(), 'the file stays so the picture can be put back');
        $this->assertStringContainsString('ui-avatars', $res->json('url'));
    }

    public function test_cover_can_be_removed_and_its_media_deleted(): void
    {
        $me = User::factory()->create(['cover' => null]);
        $this->actingAs($me)->postJson('/profile/cover', ['cover' => UploadedFile::fake()->image('c.png', 1200, 400)])->assertOk();
        $this->assertNotNull($me->fresh()->cover);

        $this->actingAs($me)->deleteJson('/profile/cover')->assertOk();

        $this->assertNull($me->fresh()->cover);
        $this->assertSame(0, Media::count());
    }

    public function test_removing_when_nothing_is_set_is_harmless_and_guests_are_refused(): void
    {
        $me = User::factory()->create(['avatar' => null, 'cover' => null]);
        $this->actingAs($me)->deleteJson('/profile/avatar')->assertOk();
        $this->actingAs($me)->deleteJson('/profile/cover')->assertOk();

        auth()->logout();
        $this->deleteJson('/profile/avatar')->assertStatus(401);
    }

    public function test_edit_page_shows_remove_buttons_only_when_set(): void
    {
        $me = User::factory()->create(['avatar' => null, 'cover' => null]);
        $this->actingAs($me)->get('/profile/edit')->assertOk()->assertSee('data-remove-avatar', false);
    }
}
