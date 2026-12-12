<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use App\Support\PerRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Search draws the same cards as the feed, so it must cost the same: the
 * database is on another server and every card was asking its own questions.
 */
class SearchQueriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PerRequest::$allowInConsole = true;
    }

    protected function tearDown(): void
    {
        PerRequest::$allowInConsole = false;
        parent::tearDown();
    }

    public function test_search_does_not_run_queries_per_post(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();

        for ($i = 0; $i < 12; $i++) {
            $post = Post::create(['user_id' => $author->id, 'body' => "بوست $i"]);
            $post->likes()->create(['user_id' => $me->id]);
        }

        [, $token] = ApiToken::issue($me);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/search?q=بوست')
            ->assertOk()
            ->assertJsonCount(12, 'posts');

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Token, user, blocks, people, posts, their authors, likes, reactions,
        // polls, reposts and the other result groups. Never one per post.
        $this->assertLessThanOrEqual(28, $count, "12 posts took $count queries");
    }
}
