<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Support\PerRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The app's feed runs on phones over a slow link, and the database is on
 * another server. A feed of twenty-five posts must cost about what a feed of
 * three costs: anything else is a question asked per row.
 */
class ApiFeedQueriesTest extends TestCase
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

    /** A reader who follows five people, with $posts posts spread between them. */
    private function plant(int $posts): User
    {
        $me = User::factory()->create();
        $authors = User::factory()->count(5)->create();

        foreach ($authors as $author) {
            $me->following()->attach($author->id);
        }

        for ($i = 0; $i < $posts; $i++) {
            $post = Post::create(['user_id' => $authors[$i % 5]->id, 'body' => 'بوست '.$i]);
            Comment::create(['post_id' => $post->id, 'user_id' => $me->id, 'body' => 'تعليق']);
            $post->likes()->create(['user_id' => $me->id]);
        }

        return $me;
    }

    private function feedQueries(User $me): int
    {
        [, $plain] = ApiToken::issue($me);
        $this->app['auth']->forgetGuards();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('/api/v1/feed')->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_the_app_feed_does_not_ask_the_database_per_post(): void
    {
        $small = $this->feedQueries($this->plant(3));
        $big = $this->feedQueries($this->plant(25));

        $this->assertLessThanOrEqual($small + 4, $big, "3 posts took $small queries and 25 took $big");
    }
}
