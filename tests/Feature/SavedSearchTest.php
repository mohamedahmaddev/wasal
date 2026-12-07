<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedSearchTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    /** @return array{0: User, 1: Post, 2: Post, 3: Post} */
    private function threeSaved(User $me): array
    {
        $author = User::factory()->create();
        $laravel = Post::create(['user_id' => $author->id, 'body' => 'اتعلمت Laravel النهاردة']);
        $flutter = Post::create(['user_id' => $author->id, 'body' => 'Flutter شغال تمام']);
        $food = Post::create(['user_id' => $author->id, 'body' => 'أحسن كشري في الزقازيق']);

        foreach ([$laravel, $flutter, $food] as $post) {
            $me->savedPosts()->attach($post->id);
        }

        return [$author, $laravel, $flutter, $food];
    }

    public function test_the_app_searches_inside_saved_posts(): void
    {
        $me = User::factory()->create();
        $this->threeSaved($me);
        $h = $this->headers($me);

        $all = $this->withHeaders($h)->getJson('/api/v1/saved')->assertOk();
        $this->assertCount(3, $all->json('data'));

        $hits = $this->withHeaders($h)->getJson('/api/v1/saved?q=laravel')->assertOk();
        $this->assertCount(1, $hits->json('data'));
        $this->assertStringContainsString('Laravel', $hits->json('data.0.body'));

        // Case does not matter, and a word nobody saved finds nothing.
        $this->withHeaders($h)->getJson('/api/v1/saved?q=FLUTTER')->assertOk()->assertJsonCount(1, 'data');
        $this->withHeaders($h)->getJson('/api/v1/saved?q=بلايستيشن')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_website_searches_inside_saved_posts(): void
    {
        $me = User::factory()->create();
        $this->threeSaved($me);

        $this->actingAs($me)->get(route('posts.saved'))
            ->assertOk()
            ->assertSee('أحسن كشري')
            ->assertSee('Laravel');

        $this->actingAs($me)->get(route('posts.saved', ['q' => 'كشري']))
            ->assertOk()
            ->assertSee('أحسن كشري')
            ->assertDontSee('Flutter شغال تمام');

        $this->actingAs($me)->get(route('posts.saved', ['q' => 'حاجة مش موجودة']))
            ->assertOk()
            ->assertSee('مفيش حاجة محفوظة');
    }

    public function test_a_post_someone_else_saved_never_shows_up(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $author = User::factory()->create();
        $mine = Post::create(['user_id' => $author->id, 'body' => 'حاجة محفوظة عندي']);
        $theirs = Post::create(['user_id' => $author->id, 'body' => 'حاجة محفوظة عنده']);
        $me->savedPosts()->attach($mine->id);
        $other->savedPosts()->attach($theirs->id);

        $this->withHeaders($this->headers($me))->getJson('/api/v1/saved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'حاجة محفوظة عندي');
    }
}
