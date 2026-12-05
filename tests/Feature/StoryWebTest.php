<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Story;
use App\Models\StoryView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The website story player: who watched, and replying from the page. */
class StoryWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_offers_a_reply_box_on_someone_elses_story(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->actingAs($viewer)
            ->get("/stories/@{$author->username}")
            ->assertOk()
            ->assertSee('story-reply', false);
    }

    public function test_opening_a_story_on_the_web_counts_a_view(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->actingAs($viewer)
            ->postJson("/stories/{$story->id}/view")
            ->assertOk()
            ->assertJsonPath('views', 1);

        $this->actingAs($viewer)
            ->postJson("/stories/{$story->id}/view")
            ->assertOk()
            ->assertJsonPath('views', 1);

        $this->assertSame(1, StoryView::where('story_id', $story->id)->count());
    }

    public function test_the_owner_gets_the_viewer_list_and_others_are_refused(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->actingAs($viewer)->postJson("/stories/{$story->id}/view")->assertOk();

        $this->actingAs($author)
            ->getJson("/stories/{$story->id}/viewers")
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.username', $viewer->username);

        $this->actingAs($viewer)
            ->getJson("/stories/{$story->id}/viewers")
            ->assertForbidden();
    }

    public function test_replying_from_the_web_page_sends_the_author_a_message(): void
    {
        $author = User::factory()->create(['message_privacy' => 'everyone']);
        $viewer = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->actingAs($viewer)
            ->post("/stories/{$story->id}/reply", ['body' => 'رد من الموقع'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(1, Message::where('sender_id', $viewer->id)->where('receiver_id', $author->id)->count());
        $this->assertSame('رد من الموقع', Message::first()->body);
    }

    public function test_an_empty_reply_is_refused(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $story = Story::create(['user_id' => $author->id, 'body' => 'ستوري']);

        $this->actingAs($viewer)
            ->post("/stories/{$story->id}/reply", ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, Message::count());
    }

    public function test_the_composer_has_a_caption_field_and_stores_the_words(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/')->assertOk()->assertSee('story-body', false);

        $this->actingAs($me)->post('/stories', [
            'body' => 'قهوة الصبح',
            'audience' => 'everyone',
        ])->assertRedirect();

        $this->assertSame('قهوة الصبح', Story::where('user_id', $me->id)->first()?->body);
    }
}
