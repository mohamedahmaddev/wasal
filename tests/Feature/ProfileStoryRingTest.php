<?php

namespace Tests\Feature;

use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A profile should say there is a story to watch, the way the feed's rings do. */
class ProfileStoryRingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_links_to_the_story_when_there_is_one(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Story::create(['user_id' => $other->id, 'body' => 'ستوري النهاردة', 'audience' => 'everyone']);

        $this->actingAs($me)->get('/@'.$other->username)
            ->assertOk()
            ->assertSee(route('stories.show', $other), false);
    }

    public function test_a_profile_without_stories_has_no_ring(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->get('/@'.$other->username)
            ->assertOk()
            ->assertDontSee(route('stories.show', $other), false);
    }

    public function test_an_expired_story_leaves_no_ring(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $story = Story::create(['user_id' => $other->id, 'body' => 'ستوري قديم', 'audience' => 'everyone']);
        $story->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->actingAs($me)->get('/@'.$other->username)
            ->assertOk()
            ->assertDontSee(route('stories.show', $other), false);
    }
}
