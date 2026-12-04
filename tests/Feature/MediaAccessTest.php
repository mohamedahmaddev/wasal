<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Message;
use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaAccessTest extends TestCase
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

    public function test_a_guest_cannot_fetch_a_file(): void
    {
        $owner = User::factory()->create();
        $media = $this->media($owner, 'posts');

        $this->get("/media/{$media->id}")->assertRedirect('/login');
    }

    public function test_a_chat_photo_is_only_for_its_two_sides(): void
    {
        $sender = User::factory()->create();
        $receiver = User::factory()->create();
        $stranger = User::factory()->create();
        $media = $this->media($sender, 'chat');
        Message::create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'image' => 'media:'.$media->id,
        ]);

        $this->actingAs($sender)->get("/media/{$media->id}")->assertOk();
        $this->actingAs($receiver)->get("/media/{$media->id}")->assertOk();
        $this->actingAs($stranger)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_a_voice_note_is_private_too(): void
    {
        $sender = User::factory()->create();
        $stranger = User::factory()->create();
        $media = $this->media($sender, 'chat/voice');
        Message::create(['sender_id' => $sender->id, 'receiver_id' => User::factory()->create()->id, 'audio' => 'media:'.$media->id]);

        $this->actingAs($stranger)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_a_followers_only_story_is_not_for_strangers(): void
    {
        $author = User::factory()->create(['story_privacy' => 'followers']);
        $follower = User::factory()->create();
        $stranger = User::factory()->create();
        $author->followers()->attach($follower->id);
        $media = $this->media($author, 'stories');
        Story::create(['user_id' => $author->id, 'image' => 'media:'.$media->id]);

        $this->actingAs($follower)->get("/media/{$media->id}")->assertOk();
        $this->actingAs($stranger)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_a_blocked_person_cannot_see_a_post_photo(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->blockedUsers()->attach($other->id);
        $media = $this->media($owner, 'posts');
        Post::create(['user_id' => $owner->id, 'body' => 'x', 'image' => 'media:'.$media->id]);

        $this->actingAs($other)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_an_avatar_is_visible_to_any_signed_in_person(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $media = $this->media($owner, 'avatars');

        $this->actingAs($stranger)->get("/media/{$media->id}")->assertOk();
    }

    public function test_the_file_is_served_as_private(): void
    {
        $owner = User::factory()->create();
        $media = $this->media($owner, 'avatars');

        $res = $this->actingAs($owner)->get("/media/{$media->id}")->assertOk();
        $this->assertStringContainsString('private', (string) $res->headers->get('Cache-Control'));
    }
}
