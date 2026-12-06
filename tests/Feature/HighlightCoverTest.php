<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The owner can choose which story is the cover of a highlight. */
class HighlightCoverTest extends TestCase
{
    use RefreshDatabase;

    private function setUpHighlight(): array
    {
        $me = User::factory()->create();
        $one = Story::create(['user_id' => $me->id, 'image' => 'stories/a.jpg']);
        $two = Story::create(['user_id' => $me->id, 'image' => 'stories/b.jpg']);
        $h = $me->highlights()->create(['title' => 'x']);
        $h->stories()->sync([$one->id, $two->id]);

        return [$me, $h, $one, $two];
    }

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_cover_defaults_to_newest_then_follows_the_pick(): void
    {
        [$me, $h, $one, $two] = $this->setUpHighlight();
        $this->assertSame($two->id, $h->fresh()->cover()->id);

        $this->actingAs($me)->post(route('highlights.cover', $h), ['story_id' => $one->id])->assertRedirect();
        $this->assertSame($one->id, $h->fresh()->cover()->id);
    }

    public function test_only_the_owner_picks_and_only_from_the_highlight(): void
    {
        [$me, $h, $one] = $this->setUpHighlight();
        $other = User::factory()->create();
        $foreign = Story::create(['user_id' => $other->id, 'image' => 'stories/c.jpg']);

        $this->actingAs($other)->post(route('highlights.cover', $h), ['story_id' => $one->id])->assertForbidden();
        $this->actingAs($me)->post(route('highlights.cover', $h), ['story_id' => $foreign->id])->assertStatus(422);
    }

    public function test_the_app_sets_the_cover(): void
    {
        [$me, $h, $one] = $this->setUpHighlight();

        $this->withHeaders($this->headers($me))->putJson('/api/v1/highlights/'.$h->id.'/cover', ['story_id' => $one->id])
            ->assertOk()->assertJsonPath('highlight.cover_story_id', $one->id);
    }

    public function test_deleting_the_picked_story_falls_back_to_newest(): void
    {
        [$me, $h, $one, $two] = $this->setUpHighlight();
        $h->update(['cover_story_id' => $one->id]);
        $one->delete();

        $this->assertSame($two->id, $h->fresh()->cover()->id);
    }
}
