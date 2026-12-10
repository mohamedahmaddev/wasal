<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The feed ends at the last post, which leaves a reader with nowhere to go.
 * The bottom of the page offers people to follow and the tags in use.
 */
class FeedDiscoveryCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_end_of_the_feed_offers_people_and_tags(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create(['name' => 'صاحبي']);
        $stranger = User::factory()->create(['name' => 'حد غريب']);
        $me->following()->attach($friend->id);

        $post = Post::create(['user_id' => $friend->id, 'body' => 'قهوة الصبح #قهوة']);
        $tag = Hashtag::firstOrCreate(['name' => 'قهوة']);
        $post->hashtags()->syncWithoutDetaching([$tag->id]);

        $this->actingAs($me)->get('/')
            ->assertOk()
            ->assertSee('ناس ممكن تعرفهم')
            ->assertSee('حد غريب')
            ->assertSee('الترند دلوقتي')
            ->assertSee('#قهوة', false);
    }

    public function test_an_empty_feed_does_not_repeat_the_cards(): void
    {
        $me = User::factory()->create();

        // With nothing to read the page already carries the "start following
        // people" card, so the trending card must not show up on its own.
        $this->actingAs($me)->get('/')
            ->assertOk()
            ->assertDontSee('الترند دلوقتي');
    }
}
