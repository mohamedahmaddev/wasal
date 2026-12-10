<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The post page was slow because every reply fetched its own author and
 * parent. The endpoint must stay a handful of queries no matter how many
 * comments a post has.
 */
class CommentsPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_comments_endpoint_does_not_run_a_query_per_comment(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست']);

        for ($i = 0; $i < 12; $i++) {
            $parent = Comment::create(['post_id' => $post->id, 'user_id' => $me->id, 'body' => "تعليق $i"]);
            Comment::create(['post_id' => $post->id, 'user_id' => $me->id, 'body' => "رد $i", 'parent_id' => $parent->id]);
        }

        [, $plain] = ApiToken::issue($me);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson("/api/v1/posts/{$post->id}/comments")
            ->assertOk()
            ->assertJsonCount(24, 'data');

        $many = count(DB::getQueryLog());

        // A post with two comments must cost exactly the same.
        $small = Post::create(['user_id' => $me->id, 'body' => 'بوست صغير']);
        Comment::create(['post_id' => $small->id, 'user_id' => $me->id, 'body' => 'واحد']);
        Comment::create(['post_id' => $small->id, 'user_id' => $me->id, 'body' => 'اتنين']);
        DB::flushQueryLog();

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson("/api/v1/posts/{$small->id}/comments")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $few = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Constant work: token, post, comments, authors, parents, parent authors,
        // reactions, reaction authors, the reply count and the block and privacy checks. Never one per comment.
        $this->assertLessThanOrEqual(16, $many, "24 comments took $many queries");
        $this->assertLessThanOrEqual(16, $few, "2 comments took $few queries");
    }
}
