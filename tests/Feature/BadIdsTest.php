<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A word where an id should be is a wrong link, not a server fault. These
 * addresses used to reach the database and come back as a 500, which fills the
 * logs and tells a crawler the site is broken.
 */
class BadIdsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_word_in_place_of_an_id_is_a_plain_not_found(): void
    {
        foreach (['/posts/abc', '/posts/abc/likes', '/media/abc', '/events/abc', '/highlights/abc'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_the_api_answers_the_same_way(): void
    {
        $me = User::factory()->create();
        [, $token] = ApiToken::issue($me);

        foreach (['/api/v1/posts/abc', '/api/v1/posts/abc/comments'] as $url) {
            $this->withHeader('Authorization', 'Bearer '.$token)->getJson($url)->assertNotFound();
        }
    }

    public function test_the_id_patterns_are_in_place(): void
    {
        // SQLite answers 404 on its own for a word against a number column; the
        // live database answers 500. The pattern is what keeps them the same.
        $patterns = \Illuminate\Support\Facades\Route::getPatterns();

        foreach (['post', 'comment', 'story', 'media', 'highlight', 'event', 'message'] as $id) {
            $this->assertSame('[0-9]+', $patterns[$id] ?? null, $id.' has no numeric pattern');
        }
    }

    public function test_a_real_id_still_opens(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست']);

        $this->actingAs($me)->get('/posts/'.$post->id)->assertOk();
    }
}
