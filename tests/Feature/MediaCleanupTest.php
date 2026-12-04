<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Group;
use App\Models\Media;
use App\Models\Message;
use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaCleanupTest extends TestCase
{
    use RefreshDatabase;

    private function photo(User $owner, string $folder = 'chat'): string
    {
        $media = Media::create([
            'user_id' => $owner->id,
            'folder' => $folder,
            'mime' => 'image/png',
            'byte_size' => 4,
            'data' => 'PNG!',
        ]);

        return 'media:'.$media->id;
    }

    public function test_deleting_a_message_deletes_its_photo(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $image = $this->photo($me);

        $message = Message::create([
            'sender_id' => $me->id,
            'receiver_id' => $other->id,
            'image' => $image,
            'kind' => 'image',
        ]);

        $mediaId = (int) substr($image, 6);
        $message->delete();

        $this->assertNull(Media::find($mediaId));
    }

    public function test_deleting_a_group_deletes_its_cover(): void
    {
        $owner = User::factory()->create();
        $cover = $this->photo($owner, 'covers');

        $group = Group::create(['name' => 'قافلة', 'slug' => 'qafila', 'privacy' => 'public', 'owner_id' => $owner->id, 'cover' => $cover]);

        $mediaId = (int) substr($cover, 6);
        $group->delete();

        $this->assertNull(Media::find($mediaId));
    }

    public function test_deleting_a_story_deletes_its_photo(): void
    {
        $me = User::factory()->create();
        $image = $this->photo($me, 'stories');

        $story = Story::create(['user_id' => $me->id, 'image' => $image, 'audience' => 'public']);

        $mediaId = (int) substr($image, 6);
        $story->delete();

        $this->assertNull(Media::find($mediaId));
    }

    public function test_deleting_a_voice_comment_deletes_the_audio(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست']);
        $audio = $this->photo($me, 'comments');

        $comment = Comment::create(['user_id' => $me->id, 'post_id' => $post->id, 'audio' => $audio]);

        $mediaId = (int) substr($audio, 6);
        $comment->delete();

        $this->assertNull(Media::find($mediaId));
    }

    public function test_a_post_deleted_through_the_service_does_not_blow_up(): void
    {
        $me = User::factory()->create();
        $image = $this->photo($me, 'posts');
        $post = Post::create(['user_id' => $me->id, 'body' => 'بصورة', 'image' => $image]);

        // The service already deletes the image; the observer must not mind.
        app(MediaService::class)->delete($post->image);
        $post->delete();

        $this->assertNull(Media::find((int) substr($image, 6)));
        $this->assertSame(0, Post::count());
    }

    public function test_the_thumbnail_goes_with_the_photo(): void
    {
        $me = User::factory()->create();
        $thumb = Media::create(['user_id' => $me->id, 'folder' => 'chat', 'mime' => 'image/png', 'byte_size' => 3, 'data' => 'THM']);
        $main = Media::create(['user_id' => $me->id, 'folder' => 'chat', 'mime' => 'image/png', 'byte_size' => 4, 'data' => 'PNG!', 'thumb_id' => $thumb->id]);

        $other = User::factory()->create();
        $message = Message::create(['sender_id' => $me->id, 'receiver_id' => $other->id, 'image' => 'media:'.$main->id, 'kind' => 'image']);
        $message->delete();

        $this->assertNull(Media::find($main->id));
        $this->assertNull(Media::find($thumb->id));
    }
}
