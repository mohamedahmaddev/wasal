<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_cover_can_be_uploaded_and_answers_json(): void
    {
        $me = User::factory()->create(['cover' => null]);

        $res = $this->actingAs($me)->postJson('/profile/cover', [
            'cover' => UploadedFile::fake()->image('cover.png', 1200, 400),
        ])->assertOk();

        $this->assertNotEmpty($me->fresh()->cover);
        $this->assertNotEmpty($res->json('url'));
        $this->assertSame('اتغير الغلاف ✅', $res->json('message'));
    }

    public function test_a_jpeg_cover_works(): void
    {
        $me = User::factory()->create(['cover' => null]);

        $this->actingAs($me)->postJson('/profile/cover', [
            'cover' => UploadedFile::fake()->image('cover.jpg', 900, 300),
        ])->assertOk();

        $this->assertNotEmpty($me->fresh()->cover);
    }

    public function test_a_non_image_cover_is_refused(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/profile/cover', [
            'cover' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ])->assertStatus(422);
    }

    public function test_the_profile_page_uses_the_uploaded_cover(): void
    {
        $me = User::factory()->create(['cover' => null]);
        $this->actingAs($me)->postJson('/profile/cover', ['cover' => UploadedFile::fake()->image('c.png', 600, 200)])->assertOk();
        $url = $me->fresh()->coverUrl();

        $this->actingAs($me)->get('/@'.$me->username)
            ->assertOk()
            ->assertSee($url, false);
    }

    public function test_the_old_cover_is_replaced(): void
    {
        $me = User::factory()->create(['cover' => null]);
        $this->actingAs($me)->postJson('/profile/cover', ['cover' => UploadedFile::fake()->image('one.png', 600, 200)])->assertOk();
        $first = $me->fresh()->cover;

        $this->actingAs($me)->postJson('/profile/cover', ['cover' => UploadedFile::fake()->image('two.png', 600, 200)])->assertOk();

        $this->assertNotSame($first, $me->fresh()->cover);
    }

    public function test_a_tall_cover_is_cropped_to_a_wide_band(): void
    {
        $me = User::factory()->create(['cover' => null]);

        $this->actingAs($me)->postJson('/profile/cover', [
            'cover' => UploadedFile::fake()->image('tall.jpg', 900, 1600),
        ])->assertOk();

        $bytes = Storage::disk('public')->get($me->fresh()->cover);
        $image = imagecreatefromstring($bytes);
        $this->assertNotFalse($image);

        $ratio = imagesx($image) / imagesy($image);
        // 16:9 with a pixel of rounding either way.
        $this->assertEqualsWithDelta(16 / 9, $ratio, 0.02);
        $this->assertLessThan(1601, imagesx($image));
    }

    public function test_a_wide_cover_keeps_its_band_ratio(): void
    {
        $me = User::factory()->create(['cover' => null]);

        $this->actingAs($me)->postJson('/profile/cover', [
            'cover' => UploadedFile::fake()->image('wide.jpg', 2000, 600),
        ])->assertOk();

        $image = imagecreatefromstring(Storage::disk('public')->get($me->fresh()->cover));

        $this->assertEqualsWithDelta(16 / 9, imagesx($image) / imagesy($image), 0.02);
    }
}
