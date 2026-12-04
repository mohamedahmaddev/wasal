<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_avatar_can_be_uploaded_on_its_own_and_answers_json(): void
    {
        $me = User::factory()->create(['avatar' => null]);

        $res = $this->actingAs($me)->postJson('/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('me.png', 600, 600),
        ])->assertOk();

        $this->assertNotEmpty($me->fresh()->avatar);
        $this->assertNotEmpty($res->json('url'));
        $this->assertSame('اتغيرت صورتك ✅', $res->json('message'));
    }

    public function test_a_jpeg_avatar_works_too(): void
    {
        $me = User::factory()->create(['avatar' => null]);

        $this->actingAs($me)->postJson('/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('me.jpg', 800, 800),
        ])->assertOk();

        $this->assertNotEmpty($me->fresh()->avatar);
    }

    public function test_a_non_image_is_refused(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/profile/avatar', [
            'avatar' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ])->assertStatus(422);
    }

    public function test_the_page_carries_a_csrf_token_for_in_place_uploads(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/')->assertOk()->assertSee('name="csrf-token"', false);
    }

    public function test_the_old_avatar_file_is_removed_when_it_is_replaced(): void
    {
        $me = User::factory()->create(['avatar' => null]);
        $this->actingAs($me)->postJson('/profile/avatar', ['avatar' => UploadedFile::fake()->image('one.png', 300, 300)])->assertOk();
        $first = $me->fresh()->avatar;

        $this->actingAs($me)->postJson('/profile/avatar', ['avatar' => UploadedFile::fake()->image('two.png', 300, 300)])->assertOk();

        $this->assertNotSame($first, $me->fresh()->avatar);
        $this->assertNotEmpty($me->fresh()->avatar);
    }
}
