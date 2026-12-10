<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "مش مهتم" has to mean it everywhere, not only in the feed. */
class NotInterestedEverywhereTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_a_post_i_am_not_interested_in_stays_out_of_search_and_the_hashtag_page(): void
    {
        $me = User::factory()->create(['username' => 'bored_one']);
        $author = User::factory()->create(['username' => 'bored_author']);
        $hidden = Post::create(['user_id' => $author->id, 'body' => 'عرض خاص على الشنط #شنط']);
        $kept = Post::create(['user_id' => $author->id, 'body' => 'عرض تاني على الشنط #شنط']);
        $me->hiddenPosts()->attach($hidden->id);

        $tag = Hashtag::create(['name' => 'شنط']);
        $tag->posts()->attach([$hidden->id, $kept->id]);

        $html = $this->actingAs($me)->get('/search?q=الشنط')->assertOk()->getContent();
        $this->assertStringContainsString('عرض تاني', $html);
        $this->assertStringNotContainsString('عرض خاص', $html);

        $page = $this->actingAs($me)->get('/hashtags/شنط')->assertOk()->getContent();
        $this->assertStringContainsString('عرض تاني', $page);
        $this->assertStringNotContainsString('عرض خاص', $page);

        $rows = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/search?q=الشنط')
            ->assertOk()
            ->json('posts');

        $bodies = collect($rows)->pluck('body')->implode(' ');
        $this->assertStringContainsString('عرض تاني', $bodies);
        $this->assertStringNotContainsString('عرض خاص', $bodies);
    }
}
