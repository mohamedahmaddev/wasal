<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Services\MutedWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A word someone muted is a word they do not want to run into: it has to stay
 * out of search and the hashtag pages, not only out of the feed.
 */
class MutedWordsSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_and_the_dropdown_leave_the_muted_post_out(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $hidden = Post::create(['user_id' => $author->id, 'body' => 'كلام عن السياسة النهاردة']);
        $kept = Post::create(['user_id' => $author->id, 'body' => 'كلام عن الكورة النهاردة']);

        app(MutedWords::class)->add($me, 'السياسة');

        $this->actingAs($me)->get('/search?q='.urlencode('النهاردة'))
            ->assertOk()
            ->assertSee($kept->body)
            ->assertDontSee($hidden->body);

        $this->actingAs($me)->getJson('/search/suggest?q='.urlencode('النهاردة'))
            ->assertOk()
            ->assertJsonCount(1, 'posts');
    }

    public function test_a_hashtag_page_leaves_it_out_too(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $hidden = Post::create(['user_id' => $author->id, 'body' => 'بوست سياسة #خبر']);
        Hashtag::firstOrCreate(['name' => 'خبر'])->posts()->attach($hidden->id);

        app(MutedWords::class)->add($me, 'سياسة');

        $this->actingAs($me)->get('/hashtags/خبر')->assertOk()->assertDontSee($hidden->body);
    }

    public function test_the_app_api_keeps_the_same_rule(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $hidden = Post::create(['user_id' => $author->id, 'body' => 'كلام عن السياسة النهاردة']);
        Hashtag::firstOrCreate(['name' => 'خبر'])->posts()->attach($hidden->id);

        app(MutedWords::class)->add($me, 'السياسة');
        [, $token] = ApiToken::issue($me);
        $auth = ['Authorization' => 'Bearer '.$token];

        $search = $this->withHeaders($auth)->getJson('/api/v1/search?q='.urlencode('النهاردة'))->assertOk();
        $this->assertNull($search->json('posts.0.body'));

        $tag = $this->withHeaders($auth)->getJson('/api/v1/hashtags/'.urlencode('خبر'))->assertOk();
        $this->assertNull($tag->json('data.0.body'));
    }
}
