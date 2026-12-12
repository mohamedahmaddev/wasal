<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Taking the profile picture off is not the same as throwing it away: the
 * profile falls back to the default, and the file stays where it was, so the
 * same picture can be put back without asking anyone to upload it again.
 */
class AvatarRemovalTest extends TestCase
{
    use RefreshDatabase;

    private function userWithAvatar(): array
    {
        $me = User::factory()->create();
        $media = Media::create([
            'user_id' => $me->id,
            'folder' => 'avatars',
            'mime' => 'image/png',
            'byte_size' => 4,
            'data' => 'abcd',
        ]);
        $me->forceFill(['avatar' => 'media:'.$media->id])->save();

        return [$me->fresh(), $media];
    }

    public function test_the_profile_falls_back_and_the_file_stays(): void
    {
        [$me, $media] = $this->userWithAvatar();

        $link = \App\Services\MediaService::signedUrlFor($me->avatar);
        $this->get($link)->assertOk();
        $this->actingAs($me)->deleteJson(route('profile.avatar.remove'))->assertOk();

        $me->refresh();
        $this->assertNull($me->avatar, 'the profile shows the default again');
        $this->assertDatabaseHas('media', ['id' => $media->id]);
        $this->assertNotNull(Media::find($media->id), 'the picture is kept, so it can be put back');
        $this->app['auth']->forgetGuards();
        $this->get($link)->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('media.show', $media))->assertForbidden();
        $this->actingAs($me)->get(route('media.show', $media))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }
}
