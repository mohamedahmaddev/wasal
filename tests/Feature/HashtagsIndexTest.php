<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The sidebar only had room for a handful of tags, so a tag from last week was
 * impossible to find again. This page is the whole list, searchable.
 */
class HashtagsIndexTest extends TestCase
{
    use RefreshDatabase;

    private function write(User $author, string $body, string ...$tags): Post
    {
        $post = Post::create(['user_id' => $author->id, 'body' => $body]);

        foreach ($tags as $tag) {
            Hashtag::firstOrCreate(['name' => $tag])->posts()->attach($post->id);
        }

        return $post;
    }

    public function test_the_page_lists_every_tag_that_has_a_post(): void
    {
        $me = User::factory()->create();
        $this->write($me, 'بوست عن #رياضة', 'رياضة');
        $this->write($me, 'بوست عن #قراية', 'قراية');
        Hashtag::create(['name' => 'فاضي']);

        $res = $this->actingAs($me)->get('/hashtags')->assertOk();
        $names = collect($res->viewData('hashtags')->items())->pluck('name')->all();

        $this->assertContains('رياضة', $names);
        $this->assertContains('قراية', $names);
        $this->assertNotContains('فاضي', $names);
    }

    public function test_the_search_narrows_the_list(): void
    {
        $me = User::factory()->create();
        $this->write($me, 'بوست عن #رياضة', 'رياضة');
        $this->write($me, 'بوست عن #قراية', 'قراية');

        $res = $this->actingAs($me)->get('/hashtags?q=ريا')->assertOk();
        $names = collect($res->viewData('hashtags')->items())->pluck('name')->all();

        $this->assertSame(['رياضة'], $names);
    }

    public function test_the_sidebar_links_to_the_full_list(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/')->assertOk()->assertSee(route('hashtags.index'), false);
    }

    public function test_the_api_can_search_the_same_list(): void
    {
        $me = User::factory()->create();
        $this->write($me, 'بوست عن #رياضة', 'رياضة');
        $this->write($me, 'بوست عن #قراية', 'قراية');
        [, $plain] = ApiToken::issue($me);

        $res = $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/hashtags?q=ريا')
            ->assertOk()
            ->json();

        $this->assertSame(['رياضة'], array_column($res['hashtags'], 'name'));
    }
}
