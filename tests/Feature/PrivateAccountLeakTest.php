<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A private account's post is not findable from the outside either: search, the
 * search dropdown, a hashtag page and the post's own link all follow the same
 * rule the feed and the profile follow.
 */
class PrivateAccountLeakTest extends TestCase
{
    use RefreshDatabase;

    private function privateAuthorWithPost(): array
    {
        $owner = User::factory()->create(['is_private' => true]);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'خطة سرية secretplan']);

        return [$owner, $post];
    }

    public function test_search_does_not_return_a_private_accounts_post(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/search?q=secretplan')->assertOk()->assertDontSee($post->body);

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->get('/search?q=secretplan')->assertOk()->assertSee($post->body);
    }

    public function test_the_search_dropdown_leaves_it_out(): void
    {
        [$owner] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->getJson('/search/suggest?q=secretplan')->assertOk()->assertJsonCount(0, 'posts');

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->getJson('/search/suggest?q=secretplan')->assertOk()->assertJsonCount(1, 'posts');
    }

    public function test_a_hashtag_page_hides_the_post_and_does_not_count_it(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        Hashtag::firstOrCreate(['name' => 'khass'])->posts()->attach($post->id);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/hashtags/khass')->assertOk()->assertDontSee($post->body);
        $this->actingAs($stranger)->get('/hashtags')->assertOk()->assertDontSee('#khass');

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->get('/hashtags/khass')->assertOk()->assertSee($post->body);
        $this->actingAs($stranger)->get('/hashtags')->assertOk()->assertSee('khass');
    }

    public function test_the_post_link_is_closed_to_a_guest_and_a_stranger(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();

        $this->get('/posts/'.$post->id)->assertForbidden();
        $this->actingAs($stranger)->get('/posts/'.$post->id)->assertForbidden();

        $this->actingAs($owner)->get('/posts/'.$post->id)->assertOk()->assertSee($post->body);

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->get('/posts/'.$post->id)->assertOk()->assertSee($post->body);
    }

    public function test_the_app_api_keeps_the_same_rule(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        Hashtag::firstOrCreate(['name' => 'khass'])->posts()->attach($post->id);
        $stranger = User::factory()->create();
        [, $token] = ApiToken::issue($stranger);
        $auth = ['Authorization' => 'Bearer '.$token];

        $search = $this->withHeaders($auth)->getJson('/api/v1/search?q=secretplan')->assertOk();
        $this->assertStringNotContainsString('secretplan', $search->getContent());

        $tag = $this->withHeaders($auth)->getJson('/api/v1/hashtags/khass')->assertOk();
        $this->assertStringNotContainsString('secretplan', $tag->getContent());

        $this->withHeaders($auth)->getJson('/api/v1/posts/'.$post->id)->assertForbidden();

        $stranger->following()->attach($owner->id);

        $search = $this->withHeaders($auth)->getJson('/api/v1/search?q=secretplan')->assertOk();
        $this->assertStringContainsString('secretplan', $search->getContent());

        $this->withHeaders($auth)->getJson('/api/v1/posts/'.$post->id)->assertOk();
    }
}
