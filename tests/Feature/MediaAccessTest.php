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

        // No session, no token, no signature: the file stays private.
        $this->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_a_signed_link_opens_without_a_session_so_the_app_can_load_it(): void
    {
        $owner = User::factory()->create();
        $media = $this->media($owner, 'stories');
        Story::create(['user_id' => $owner->id, 'image' => 'media:'.$media->id]);

        $url = \App\Services\MediaService::signedUrlFor('media:'.$media->id);

        $this->assertStringContainsString('signature=', (string) $url);
        $this->get($url)->assertOk();
        $this->get($url.'x')->assertForbidden();
    }

    public function test_the_mobile_api_hands_out_signed_links_for_story_images(): void
    {
        $me = User::factory()->create();
        $media = $this->media($me, 'stories');
        \App\Models\Story::create(['user_id' => $me->id, 'image' => 'media:'.$media->id]);

        [, $plain] = \App\Models\ApiToken::issue($me);
        $res = $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/stories')->assertOk();

        $url = $res->json('data.0.stories.0.image');
        $this->assertStringContainsString('signature=', (string) $url);
        $this->get($url)->assertOk();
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
        $owner->forceFill(['avatar' => 'media:'.$media->id])->save();

        $this->actingAs($stranger)->get("/media/{$media->id}")->assertOk();
    }

    public function test_the_file_is_served_as_private(): void
    {
        $owner = User::factory()->create();
        $media = $this->media($owner, 'avatars');

        $res = $this->actingAs($owner)->get("/media/{$media->id}")->assertOk();
        $this->assertStringContainsString('private', (string) $res->headers->get('Cache-Control'));
    }

    public function test_a_photo_written_inside_a_closed_group_is_not_for_outsiders(): void
    {
        $author = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $group = \App\Models\Group::create([
            'name' => 'جروب مقفول', 'slug' => 'closed-photo', 'privacy' => 'private', 'owner_id' => $author->id,
        ]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $media = $this->media($author, 'posts');
        Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'x', 'image' => 'media:'.$media->id]);

        $this->actingAs($member)->get("/media/{$media->id}")->assertOk();
        $this->actingAs($outsider)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_a_photo_on_a_private_account_is_not_for_strangers(): void
    {
        $author = User::factory()->create(['is_private' => true]);
        $follower = User::factory()->create();
        $stranger = User::factory()->create();
        $author->followers()->attach($follower->id);

        $media = $this->media($author, 'posts');
        Post::create(['user_id' => $author->id, 'body' => 'x', 'image' => 'media:'.$media->id]);

        $this->actingAs($follower)->get("/media/{$media->id}")->assertOk();
        $this->actingAs($stranger)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_a_voice_note_on_a_comment_follows_the_post_it_sits_on(): void
    {
        $author = User::factory()->create();
        $outsider = User::factory()->create();

        $group = \App\Models\Group::create([
            'name' => 'جروب', 'slug' => 'closed-comment', 'privacy' => 'private', 'owner_id' => $author->id,
        ]);
        $group->members()->attach($author->id, ['role' => 'owner']);

        $post = Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'x']);
        $media = $this->media($author, 'comments');
        \App\Models\Comment::create(['user_id' => $author->id, 'post_id' => $post->id, 'body' => '', 'audio' => 'media:'.$media->id]);

        $this->actingAs($author)->get("/media/{$media->id}")->assertOk();
        $this->actingAs($outsider)->get("/media/{$media->id}")->assertForbidden();
    }

    public function test_an_event_cover_follows_the_event(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();

        $open = $this->media($host, 'events');
        \App\Models\Event::create([
            'user_id' => $host->id, 'title' => 'عام', 'starts_at' => now()->addDays(3),
            'privacy' => 'public', 'cover' => 'media:'.$open->id,
        ]);
        $this->actingAs($stranger)->get("/media/{$open->id}")->assertOk();

        $shut = $this->media($host, 'events');
        \App\Models\Event::create([
            'user_id' => $host->id, 'title' => 'خاص', 'starts_at' => now()->addDays(3),
            'privacy' => 'invite', 'cover' => 'media:'.$shut->id,
        ]);
        $this->actingAs($stranger)->get("/media/{$shut->id}")->assertForbidden();
        $this->actingAs($host)->get("/media/{$shut->id}")->assertOk();
    }

    /** A signed link is a borrowed key, not a permanent one. */
    public function test_a_signed_link_to_an_expired_story_is_refused(): void
    {
        $author = User::factory()->create();
        $media = $this->media($author, 'stories');
        $story = Story::create(['user_id' => $author->id, 'image' => 'media:'.$media->id]);
        $story->forceFill(['created_at' => now()->subHours(Story::LIFETIME_HOURS + 1)])->save();

        $url = \App\Services\MediaService::signedUrlFor('media:'.$media->id);

        $this->get($url)->assertForbidden();
    }

    public function test_a_signed_link_to_a_deleted_post_picture_is_refused(): void
    {
        $author = User::factory()->create();
        $media = $this->media($author, 'posts');
        $post = Post::create(['user_id' => $author->id, 'body' => 'x', 'image' => 'media:'.$media->id]);
        $post->forceFill(['archived_at' => now()])->save();

        $url = \App\Services\MediaService::signedUrlFor('media:'.$media->id);

        $this->get($url)->assertForbidden();
    }

    /** A signed link held by someone else is still checked against that someone. */
    public function test_a_signed_link_in_a_strangers_hands_is_checked_against_them(): void
    {
        $author = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $group = \App\Models\Group::create([
            'name' => 'جروب', 'slug' => 'closed-token', 'privacy' => 'private', 'owner_id' => $author->id,
        ]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $media = $this->media($author, 'posts');
        Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'x', 'image' => 'media:'.$media->id]);

        $url = \App\Services\MediaService::signedUrlFor('media:'.$media->id);

        // A member who holds the link keeps seeing it.
        [, $memberToken] = \App\Models\ApiToken::issue($member);
        $this->withHeaders(['Authorization' => 'Bearer '.$memberToken])->get($url)->assertOk();

        // An outsider who was handed the link is refused: the app sends its
        // own token, so the file is judged against them, not the signature.
        $this->app['auth']->forgetGuards();
        [, $outToken] = \App\Models\ApiToken::issue($outsider);
        $this->withHeaders(['Authorization' => 'Bearer '.$outToken])->get($url)->assertForbidden();

        // Nobody named at all: the link is the only key, as before.
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->get($url)->assertOk();
    }

    /** The small copy of a picture is still the post's picture. */
    public function test_a_post_thumbnail_opens_like_its_original(): void
    {
        $author = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $group = \App\Models\Group::create([
            'name' => 'جروب', 'slug' => 'closed-thumb', 'privacy' => 'private', 'owner_id' => $author->id,
        ]);
        $group->members()->attach($author->id, ['role' => 'owner']);
        $group->members()->attach($member->id, ['role' => 'member']);

        $media = $this->media($author, 'posts');
        $thumb = $this->media($author, 'posts');
        $media->forceFill(['thumb_id' => $thumb->id])->save();
        Post::create(['user_id' => $author->id, 'group_id' => $group->id, 'body' => 'x', 'image' => 'media:'.$media->id]);

        $this->actingAs($member)->get("/media/{$thumb->id}")->assertOk();
        $this->actingAs($outsider)->get("/media/{$thumb->id}")->assertForbidden();

        // A guest holding the signed thumbnail link still gets it.
        $url = \App\Services\MediaService::signedThumbUrlFor('media:'.$media->id);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->get($url)->assertOk();
    }

    public function test_an_svg_is_never_served_as_a_page(): void
    {
        $owner = User::factory()->create();
        $media = Media::create([
            'user_id' => $owner->id,
            'folder' => 'posts',
            'mime' => 'image/svg+xml',
            'byte_size' => 41,
            'data' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
        ]);

        $res = $this->actingAs($owner)->get("/media/{$media->id}")->assertOk();

        // Downloaded, not rendered: an SVG opened inline can run script.
        $this->assertSame('application/octet-stream', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment', (string) $res->headers->get('Content-Disposition'));
    }
}
