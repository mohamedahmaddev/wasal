<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Highlights in the app: the same pins, read from a profile. */
class ApiHighlightsTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function story(User $user, string $body = 'ستوري'): Story
    {
        return Story::create(['user_id' => $user->id, 'image' => 'stories/one.jpg', 'body' => $body]);
    }

    public function test_a_person_can_create_a_highlight_from_the_app(): void
    {
        $me = User::factory()->create();
        $one = $this->story($me);
        $two = $this->story($me);

        $res = $this->withHeaders($this->headers($me))->postJson('/api/v1/highlights', [
            'title' => 'رحلات',
            'story_ids' => [$one->id, $two->id],
        ])->assertCreated();

        $this->assertSame('رحلات', $res->json('highlight.title'));
        $this->assertSame(2, $res->json('highlight.count'));

        $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/users/'.$me->username.'/highlights')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'رحلات')
            ->assertJsonPath('data.0.count', 2);
    }

    public function test_one_highlight_lists_its_stories(): void
    {
        $me = User::factory()->create();
        $story = $this->story($me, 'على البحر');

        $this->withHeaders($this->headers($me))->postJson('/api/v1/highlights', [
            'title' => 'البحر',
            'story_ids' => [$story->id],
        ])->assertCreated();

        $highlight = StoryHighlight::firstOrFail();

        $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/highlights/'.$highlight->id)
            ->assertOk()
            ->assertJsonPath('highlight.title', 'البحر')
            ->assertJsonCount(1, 'stories');
    }

    public function test_only_the_owner_can_delete(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $story = $this->story($me);

        $this->withHeaders($this->headers($me))->postJson('/api/v1/highlights', [
            'title' => 'ذكريات',
            'story_ids' => [$story->id],
        ])->assertCreated();

        $highlight = StoryHighlight::firstOrFail();

        $this->withHeaders($this->headers($other))
            ->deleteJson('/api/v1/highlights/'.$highlight->id)
            ->assertForbidden();

        $this->withHeaders($this->headers($me))
            ->deleteJson('/api/v1/highlights/'.$highlight->id)
            ->assertOk();

        $this->assertSame(0, StoryHighlight::count());
    }

    public function test_a_highlight_cannot_be_built_from_someone_elses_stories(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirs = $this->story($other);

        $this->withHeaders($this->headers($me))->postJson('/api/v1/highlights', [
            'title' => 'مسروق',
            'story_ids' => [$theirs->id],
        ])->assertStatus(422);

        $this->assertSame(0, StoryHighlight::count());
    }
}
