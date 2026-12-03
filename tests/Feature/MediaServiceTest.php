<?php

namespace Tests\Feature;

use App\Data\UpdateProfileData;
use App\Models\User;
use App\Services\MediaService;
use App\Services\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_stores_and_deletes_an_upload_on_the_public_disk(): void
    {
        Storage::fake('public');
        $media = new MediaService;

        $path = $media->store(UploadedFile::fake()->image('photo.jpg'), 'posts');

        $this->assertNotNull($path);
        $this->assertStringStartsWith('posts/', $path);
        Storage::disk('public')->assertExists($path);

        $media->delete($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_it_ignores_a_missing_file(): void
    {
        Storage::fake('public');
        $media = new MediaService;

        $this->assertNull($media->store(null, 'posts'));
        $media->delete(null);
        $this->assertNull($media->url(null));
    }

    public function test_profile_update_replaces_the_old_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['avatar' => 'avatars/old.jpg']);
        Storage::disk('public')->put('avatars/old.jpg', 'x');

        app(ProfileService::class)->update($user, new UpdateProfileData([
            'name' => 'اسم جديد',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
        ], UploadedFile::fake()->image('new.png')));

        Storage::disk('public')->assertMissing('avatars/old.jpg');
        $this->assertNotSame('avatars/old.jpg', $user->fresh()->avatar);
        Storage::disk('public')->assertExists($user->fresh()->avatar);
    }
}
