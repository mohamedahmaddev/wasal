<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
}
