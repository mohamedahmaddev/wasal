<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\Story;
use App\Models\StoryView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoryViewAndReplyTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_opening_a_story_counts_one_view_and_opening_it_again_does_not(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $viewer->following()->attach($author->id);

        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->withHeaders($this->bearer($viewer))
            ->postJson("/api/v1/stories/{$story->id}/view")
            ->assertOk()->assertJsonPath('views', 1);

        $this->withHeaders($this->bearer($viewer))
            ->postJson("/api/v1/stories/{$story->id}/view")
            ->assertOk()->assertJsonPath('views', 1);

        $this->assertSame(1, StoryView::where('story_id', $story->id)->count());
    }

    public function test_the_owner_opening_their_own_story_is_not_a_view(): void
    {
        $author = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'بتاعي']);

        $this->withHeaders($this->bearer($author))
            ->postJson("/api/v1/stories/{$story->id}/view")
            ->assertOk()->assertJsonPath('views', 0);
    }

    public function test_a_story_i_cannot_see_cannot_be_marked_as_seen(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'للمتابعين', 'audience' => 'followers']);

        $this->withHeaders($this->bearer($stranger))
            ->postJson("/api/v1/stories/{$story->id}/view")
            ->assertForbidden();
    }

    public function test_the_owner_sees_who_watched_and_a_stranger_does_not(): void
    {
        $author = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        foreach ([$first, $second] as $watcher) {
            $this->withHeaders($this->bearer($watcher))->postJson("/api/v1/stories/{$story->id}/view")->assertOk();
        }

        $res = $this->withHeaders($this->bearer($author))
            ->getJson("/api/v1/stories/{$story->id}/viewers")
            ->assertOk()
            ->json();

        $this->assertSame(2, $res['count']);
        $names = array_column($res['data'], 'username');
        $this->assertContains($second->username, $names);
        $this->assertContains($first->username, $names);
        $this->assertNotNull($res['data'][0]['viewed_at']);

        $this->withHeaders($this->bearer($first))
            ->getJson("/api/v1/stories/{$story->id}/viewers")
            ->assertForbidden();
    }

    public function test_my_own_story_carries_its_view_count(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $viewer->following()->attach($author->id);
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->withHeaders($this->bearer($viewer))->postJson("/api/v1/stories/{$story->id}/view")->assertOk();

        $this->withHeaders($this->bearer($author))
            ->getJson('/api/v1/stories')
            ->assertOk()
            ->assertJsonPath('data.0.stories.0.views', 1);
    }

    public function test_a_reply_to_a_story_arrives_in_the_author_chat(): void
    {
        $author = User::factory()->create(['message_privacy' => 'everyone']);
        $viewer = User::factory()->create();
        $viewer->following()->attach($author->id);

        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->withHeaders($this->bearer($viewer))
            ->postJson("/api/v1/stories/{$story->id}/reply", ['body' => 'تحفة والله'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'تحفة والله');

        $message = Message::where('sender_id', $viewer->id)->where('receiver_id', $author->id)->first();
        $this->assertNotNull($message);
        $this->assertSame('تحفة والله', $message->body);
    }

    public function test_a_reply_needs_words(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->withHeaders($this->bearer($viewer))
            ->postJson("/api/v1/stories/{$story->id}/reply", ['body' => ''])
            ->assertStatus(422);
    }
}
