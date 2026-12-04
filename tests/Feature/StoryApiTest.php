<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StoryApiTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_bar_shows_my_story_and_people_i_follow_only(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();

        $me->following()->attach($friend->id);

        $mine = Story::create(['user_id' => $me->id, 'body' => 'بتاعي']);
        Story::create(['user_id' => $friend->id, 'body' => 'بتاع صاحبي']);
        Story::create(['user_id' => $stranger->id, 'body' => 'حد غريب']);

        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/stories')->assertOk()->json('data');

        $this->assertCount(2, $res);
        $this->assertTrue($res[0]['is_me']);
        $this->assertSame($me->username, $res[0]['author']['username']);
        $this->assertSame($friend->username, $res[1]['author']['username']);
        $this->assertSame('بتاع صاحبي', $res[1]['stories'][0]['body']);
        $this->assertSame($mine->id, $res[0]['stories'][0]['id']);
    }

    public function test_a_followers_only_story_opens_for_a_follower_and_closes_for_a_stranger(): void
    {
        $follower = User::factory()->create();
        $stranger = User::factory()->create();
        $author = User::factory()->create();

        $follower->following()->attach($author->id);

        Story::create(['user_id' => $author->id, 'body' => 'للمتابعين', 'audience' => 'followers']);

        $this->withHeaders($this->bearer($follower))
            ->getJson("/api/v1/users/{$author->username}/stories")
            ->assertOk()->assertJsonPath('data.count', 1);

        $this->withHeaders($this->bearer($stranger))
            ->getJson("/api/v1/users/{$author->username}/stories")
            ->assertNotFound();
    }

    public function test_hiding_my_stories_from_someone_keeps_them_out_of_their_bar(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $other->following()->attach($me->id);
        $me->storyHidden()->attach($other->id);

        Story::create(['user_id' => $me->id, 'body' => 'مخفي عنه']);

        $this->withHeaders($this->bearer($other))->getJson('/api/v1/stories')
            ->assertOk()->assertJsonPath('data', []);
    }

    public function test_an_expired_story_drops_out_of_the_bar(): void
    {
        $me = User::factory()->create();
        $old = Story::create(['user_id' => $me->id, 'body' => 'قديمة']);
        $old->forceFill(['created_at' => now()->subHours(30)])->save();

        $res = $this->withHeaders($this->bearer($me))->getJson('/api/v1/stories')->assertOk()->json('data');
        $this->assertCount(0, $res);
    }

    public function test_a_story_can_be_an_image_a_video_or_text(): void
    {
        $me = User::factory()->create();
        $headers = $this->bearer($me);

        $this->withHeaders($headers)->postJson('/api/v1/stories', [])->assertStatus(422);

        $this->withHeaders($headers)->post('/api/v1/stories', [
            'body' => 'ستوري بصورة',
            'image' => UploadedFile::fake()->image('s.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.body', 'ستوري بصورة')
            ->assertJsonPath('data.audience', 'everyone');

        $this->withHeaders($headers)->post('/api/v1/stories', [
            'video' => UploadedFile::fake()->create('clip.mp4', 300, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(2, Story::count());
        $this->assertNotNull(Story::whereNotNull('video')->first());
    }

    public function test_only_the_owner_can_delete_a_story(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = Story::create(['user_id' => $me->id, 'body' => 'ليا']);
        $theirs = Story::create(['user_id' => $other->id, 'body' => 'مش ليا']);

        $this->withHeaders($this->bearer($me))->deleteJson("/api/v1/stories/{$mine->id}")
            ->assertOk()->assertJsonPath('deleted', true);
        $this->assertNull(Story::find($mine->id));

        $this->withHeaders($this->bearer($me))->deleteJson("/api/v1/stories/{$theirs->id}")->assertForbidden();
        $this->assertNotNull(Story::find($theirs->id));
    }
}
