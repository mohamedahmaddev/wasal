<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A hashtag is typed with the same letters as any other word, so it folds too. */
class HashtagSearchShapesTest extends TestCase
{
    use RefreshDatabase;

    private function tagWithPost(string $tag, string $body): void
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => $body]);
        Hashtag::firstOrCreate(['name' => $tag])->posts()->attach($post->id);
    }

    public function test_the_hashtag_page_list_finds_the_tag_without_the_hamza(): void
    {
        $this->tagWithPost('أخبار', 'خبر النهاردة');
        $me = User::factory()->create();

        $this->actingAs($me)->get('/hashtags?q='.urlencode('اخبار'))->assertOk()->assertSee('أخبار');
    }

    public function test_the_search_page_and_its_dropdown_find_it_too(): void
    {
        $this->tagWithPost('سارة', 'كلام في #سارة');
        $me = User::factory()->create();

        $this->actingAs($me)->get('/search?q='.urlencode('ساره'))->assertOk()->assertSee('سارة');
        $this->actingAs($me)->getJson('/search/suggest?q='.urlencode('ساره'))->assertOk()->assertJsonPath('hashtags.0.name', 'سارة');
    }

    public function test_the_app_api_finds_it_too(): void
    {
        $this->tagWithPost('مدرسة', 'حاجة عن #مدرسة');
        $me = User::factory()->create();
        [, $token] = ApiToken::issue($me);
        $auth = ['Authorization' => 'Bearer '.$token];

        $list = $this->withHeaders($auth)->getJson('/api/v1/hashtags?q='.urlencode('مدرسه'))->assertOk();
        $this->assertSame('مدرسة', $list->json('hashtags.0.name'));

        $search = $this->withHeaders($auth)->getJson('/api/v1/search?q='.urlencode('مدرسه'))->assertOk();
        $this->assertSame('مدرسة', $search->json('hashtags.0.name'));
    }
}
