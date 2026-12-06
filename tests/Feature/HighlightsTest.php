<?php

namespace Tests\Feature;

use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Highlights on the website: pin archived stories to the profile. */
class HighlightsTest extends TestCase
{
    use RefreshDatabase;

    private function story(User $user, string $body = 'ستوري'): Story
    {
        return Story::create([
            'user_id' => $user->id,
            'image' => 'stories/one.jpg',
            'body' => $body,
        ]);
    }

    public function test_a_person_can_pin_their_own_archived_stories(): void
    {
        $me = User::factory()->create();
        $one = $this->story($me, 'الأولى');
        $two = $this->story($me, 'التانية');

        $this->actingAs($me)->post('/highlights', [
            'title' => 'رحلات',
            'stories' => [$one->id, $two->id],
        ])->assertRedirect();

        $highlight = StoryHighlight::firstOrFail();
        $this->assertSame($me->id, $highlight->user_id);
        $this->assertSame('رحلات', $highlight->title);
        $this->assertEqualsCanonicalizing([$one->id, $two->id], $highlight->stories()->pluck('stories.id')->all());

        $this->actingAs($me)->get('@'.$me->username)
            ->assertOk()
            ->assertSee('رحلات');
    }

    public function test_stories_belonging_to_someone_else_are_ignored(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->story($me);
        $theirs = $this->story($other);

        $this->actingAs($me)->post('/highlights', [
            'title' => 'مختلط',
            'stories' => [$mine->id, $theirs->id],
        ])->assertRedirect();

        $ids = StoryHighlight::firstOrFail()->stories()->pluck('stories.id')->all();
        $this->assertSame([$mine->id], $ids);
    }

    public function test_a_highlight_needs_a_title_and_at_least_one_story(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post('/highlights', ['title' => '', 'stories' => []])
            ->assertSessionHasErrors(['title', 'stories']);

        $this->assertSame(0, StoryHighlight::count());
    }

    public function test_only_the_owner_can_remove_a_highlight(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $story = $this->story($me);

        $this->actingAs($me)->post('/highlights', ['title' => 'ذكريات', 'stories' => [$story->id]]);
        $highlight = StoryHighlight::firstOrFail();

        $this->actingAs($other)->delete('/highlights/'.$highlight->id)->assertForbidden();
        $this->assertSame(1, StoryHighlight::count());

        $this->actingAs($me)->delete('/highlights/'.$highlight->id)->assertRedirect();
        $this->assertSame(0, StoryHighlight::count());
    }

    public function test_anyone_can_open_a_highlight_on_a_profile(): void
    {
        $me = User::factory()->create();
        $viewer = User::factory()->create();
        $story = $this->story($me, 'على البحر');

        $this->actingAs($me)->post('/highlights', ['title' => 'البحر', 'stories' => [$story->id]]);
        $highlight = StoryHighlight::firstOrFail();

        $this->actingAs($viewer)->get('/highlights/'.$highlight->id)
            ->assertOk()
            ->assertSee('البحر');
    }
}
