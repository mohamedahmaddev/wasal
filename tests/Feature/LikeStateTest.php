<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LikeStateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The feed answers "did I like this" from the likes it already loaded, so
     * this guards that the button still reflects the real state.
     */
    public function test_the_feed_marks_a_post_the_viewer_liked(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $me->following()->attach($author->id);

        $liked = Post::create(['user_id' => $author->id, 'body' => 'بوست عملتله لايك']);
        $notLiked = Post::create(['user_id' => $author->id, 'body' => 'بوست من غير لايك']);
        $liked->likes()->create(['user_id' => $me->id]);

        $response = $this->actingAs($me)->get('/');

        $response->assertOk();
        $response->assertSee('بوست عملتله لايك');
        $response->assertSee('بوست من غير لايك');
        $this->assertSame(1, substr_count($response->getContent(), 'ab like on'));
    }
}
