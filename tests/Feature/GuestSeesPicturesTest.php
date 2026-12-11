<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A post page and a profile open for someone who is not signed in, so the
 * picture on them has to open too. These used to be plain /media/{id} links,
 * which the upload guard refuses without a session, so a guest saw a broken
 * image instead of the avatar and the photo.
 */
class GuestSeesPicturesTest extends TestCase
{
    use RefreshDatabase;

    private function media(User $owner, string $folder): Media
    {
        return Media::create([
            'user_id' => $owner->id,
            'folder' => $folder,
            'mime' => 'image/png',
            'byte_size' => 4,
            'data' => 'abcd',
        ]);
    }

    /** Every /media link on the page, in the order it appears. */
    private function mediaLinks(string $html): array
    {
        preg_match_all('#https?://[^"\'\s]*?/media/\d+[^"\'\s]*#', $html, $m);

        // In the markup the query string is escaped, the way a browser reads it.
        return array_values(array_unique(array_map(
            fn ($url) => html_entity_decode($url, ENT_QUOTES | ENT_HTML5),
            $m[0],
        )));
    }

    public function test_a_guest_sees_the_avatar_and_the_photo_on_a_post_page(): void
    {
        $owner = User::factory()->create(['avatar' => null]);
        $avatar = $this->media($owner, 'avatars');
        $owner->forceFill(['avatar' => 'media:'.$avatar->id])->save();

        $post = Post::create(['user_id' => $owner->id, 'body' => 'صورة']);
        $photo = $this->media($owner, 'posts');
        $post->forceFill(['image' => 'media:'.$photo->id])->save();

        $html = $this->get("/posts/{$post->id}")->assertOk()->getContent();

        $links = $this->mediaLinks($html);
        $this->assertNotEmpty($links, 'the page has no picture link at all');
        foreach ($links as $link) {
            $this->assertStringContainsString('signature=', $link, "a guest cannot fetch {$link}");
        }

        $this->get($this->mediaLinks($html)[0])->assertOk();
        $this->get('/media/'.$photo->id)->assertForbidden();
    }

    public function test_a_guest_sees_the_avatar_on_a_profile(): void
    {
        $owner = User::factory()->create(['avatar' => null]);
        $avatar = $this->media($owner, 'avatars');
        $owner->forceFill(['avatar' => 'media:'.$avatar->id])->save();

        $html = $this->get('/@'.$owner->username)->assertOk()->getContent();

        $links = $this->mediaLinks($html);
        $this->assertNotEmpty($links, 'the profile has no picture link at all');
        foreach ($links as $link) {
            $this->assertStringContainsString('signature=', $link);
        }
    }

    public function test_a_person_without_a_picture_gets_a_stand_in_not_a_blank(): void
    {
        $owner = User::factory()->create(['avatar' => null]);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بدون صورة']);

        $this->get("/posts/{$post->id}")->assertOk()->assertSee('ui-avatars.com', false);
        $this->assertStringContainsString('ui-avatars.com', $owner->avatarUrl());
    }
}
