<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One tap on a story says "شفتها وعجبتني" without opening a chat. */
class StoryReactionTest extends TestCase
{
    use RefreshDatabase;

    private function story(User $owner): Story
    {
        return Story::create(['user_id' => $owner->id, 'body' => 'ستوري النهاردة', 'audience' => 'everyone']);
    }

    public function test_a_viewer_reacts_and_the_same_emoji_takes_it_back(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();
        $story = $this->story($owner);

        $this->actingAs($me)->post("/stories/{$story->id}/react", ['emoji' => '❤️'])->assertRedirect();
        $this->assertDatabaseHas('reactions', ['user_id' => $me->id, 'reactable_id' => $story->id, 'emoji' => '❤️']);

        $this->actingAs($me)->post("/stories/{$story->id}/react", ['emoji' => '❤️'])->assertRedirect();
        $this->assertDatabaseMissing('reactions', ['user_id' => $me->id, 'reactable_id' => $story->id]);
    }

    public function test_a_different_emoji_replaces_the_old_one(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();
        $story = $this->story($owner);

        $this->actingAs($me)->post("/stories/{$story->id}/react", ['emoji' => '❤️'])->assertRedirect();
        $this->actingAs($me)->post("/stories/{$story->id}/react", ['emoji' => '😂'])->assertRedirect();

        $this->assertSame(1, $story->reactions()->where('user_id', $me->id)->count());
        $this->assertDatabaseHas('reactions', ['user_id' => $me->id, 'reactable_id' => $story->id, 'emoji' => '😂']);
    }

    public function test_the_app_gets_the_same_toggle(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();
        $story = $this->story($owner);
        [, $plain] = ApiToken::issue($me);
        $headers = ['Authorization' => 'Bearer '.$plain];

        $this->withHeaders($headers)->postJson("/api/v1/stories/{$story->id}/react", ['emoji' => '👏'])
            ->assertOk()->assertJsonPath('emoji', '👏')->assertJsonPath('count', 1);

        $this->withHeaders($headers)->postJson("/api/v1/stories/{$story->id}/react", ['emoji' => '👏'])
            ->assertOk()->assertJsonPath('emoji', null)->assertJsonPath('count', 0);
    }

    public function test_the_story_page_offers_the_emoji_row_to_a_viewer(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();
        $story = $this->story($owner);

        $this->actingAs($me)->get('/stories/@'.$owner->username)
            ->assertOk()
            ->assertSee('story-react', false)
            ->assertSee('❤️');
    }

    public function test_the_owner_hears_about_a_reaction_but_not_about_their_own(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();
        $story = $this->story($owner);

        $this->actingAs($me)->post("/stories/{$story->id}/react", ['emoji' => '❤️'])->assertRedirect();
        $this->assertSame(1, $owner->fresh()->notifications()->count());

        // Reacting to your own story says nothing.
        $this->actingAs($owner)->post("/stories/{$story->id}/react", ['emoji' => '😂'])->assertRedirect();
        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_the_owner_sees_the_emoji_next_to_the_viewer(): void
    {
        $owner = User::factory()->create();
        $me = User::factory()->create();
        $story = $this->story($owner);
        [, $plain] = ApiToken::issue($me);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->postJson("/api/v1/stories/{$story->id}/view")->assertOk();
        $this->actingAs($me)->post("/stories/{$story->id}/react", ['emoji' => '❤️'])->assertRedirect();

        $this->actingAs($owner)->getJson("/stories/{$story->id}/viewers")
            ->assertOk()
            ->assertJsonPath('data.0.reaction', '❤️');
    }
}
