<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MediaDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['wasal.media_driver' => 'database']);
    }

    public function test_an_upload_is_stored_in_the_database_and_served_with_cache_headers(): void
    {
        $path = (new MediaService)->store(UploadedFile::fake()->image('photo.jpg', 800, 600), 'posts');

        $this->assertStringStartsWith('media:', $path);
        $this->assertSame(1, Media::count());

        $media = Media::first();
        $this->assertSame('image/jpeg', $media->mime);
        $this->assertGreaterThan(0, $media->byte_size);

        $url = MediaService::urlFor($path);
        $this->assertSame(route('media.show', $media->id), $url);

        $response = $this->get($url);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertSame((string) $media->byte_size, $response->headers->get('Content-Length'));

        $this->get($url, ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
    }

    public function test_a_large_photo_is_downscaled_before_it_is_saved(): void
    {
        $path = (new MediaService)->store(UploadedFile::fake()->image('big.jpg', 3000, 2000), 'posts');

        $this->assertStringStartsWith('media:', $path);

        $info = getimagesizefromstring(Media::first()->bytes());
        $this->assertSame(1600, $info[0]);
        $this->assertSame(1067, $info[1]);
    }

    public function test_a_user_cannot_fill_the_whole_quota(): void
    {
        config(['wasal.media_user_cap_bytes' => 1024]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        (new MediaService)->store(UploadedFile::fake()->image('big.jpg', 900, 900), 'posts');
    }

    public function test_an_upload_records_its_owner(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        (new MediaService)->store(UploadedFile::fake()->image('photo.jpg', 200, 200), 'posts');

        $this->assertSame($user->id, Media::first()->user_id);
    }

    public function test_deleting_an_upload_removes_the_row(): void
    {
        $media = new MediaService;
        $path = $media->store(UploadedFile::fake()->image('photo.png'), 'avatars');

        $media->delete($path);

        $this->assertSame(0, Media::count());
    }

    public function test_a_post_image_shows_up_through_the_media_route(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('posts.store'), [
            'body' => 'صورة من الموبايل',
            'image' => UploadedFile::fake()->image('photo.jpg', 1200, 900),
        ])->assertRedirect();

        $post = $user->posts()->first();
        $this->assertStringStartsWith('media:', (string) $post->image);
        $this->get($post->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }
}
