<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HashtagSortTest extends TestCase
{
    use RefreshDatabase;

    private function tagWithTwoPosts(User $me): Hashtag
    {
        $tag = Hashtag::create(['name' => 'وصال']);

        $old = Post::create(['user_id' => $me->id, 'body' => 'القديم المحبوب']);
        $old->forceFill(['created_at' => now()->subDays(2)])->save();
        $new = Post::create(['user_id' => $me->id, 'body' => 'الجديد']);

        $tag->posts()->attach([$old->id, $new->id]);

        // Two people liked the older post, nobody liked the newer one.
        foreach ([User::factory()->create(), User::factory()->create()] as $fan) {
            $old->likes()->create(['user_id' => $fan->id]);
        }

        return $tag;
    }

    public function test_the_tag_opens_on_the_newest_posts(): void
    {
        $me = User::factory()->create();
        $this->tagWithTwoPosts($me);

        $this->actingAs($me)->get('/hashtags/وصال')
            ->assertOk()
            ->assertSeeInOrder(['الجديد', 'القديم المحبوب']);
    }

    public function test_top_puts_the_most_liked_first(): void
    {
        $me = User::factory()->create();
        $this->tagWithTwoPosts($me);

        $this->actingAs($me)->get('/hashtags/وصال?sort=top')
            ->assertOk()
            ->assertSeeInOrder(['القديم المحبوب', 'الجديد']);
    }

    public function test_the_app_gets_the_same_sort(): void
    {
        $me = User::factory()->create();
        $this->tagWithTwoPosts($me);
        [, $plain] = \App\Models\ApiToken::issue($me);
        $h = ['Authorization' => 'Bearer '.$plain];

        $top = $this->withHeaders($h)->getJson('/api/v1/hashtags/وصال?sort=top')->assertOk()->json('data');
        $this->assertSame('القديم المحبوب', $top[0]['body'] ?? null);

        $latest = $this->withHeaders($h)->getJson('/api/v1/hashtags/وصال')->assertOk()->json('data');
        $this->assertSame('الجديد', $latest[0]['body'] ?? null);
    }
}
