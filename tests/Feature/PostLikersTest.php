<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostLikersTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_gets_everyone_who_liked_newest_first(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست بيتحب']);

        $first = User::factory()->create(['name' => 'أول واحد']);
        $second = User::factory()->create(['name' => 'تاني واحد']);

        Like::create(['post_id' => $post->id, 'user_id' => $first->id])->forceFill(['created_at' => now()->subHour()])->save();
        Like::create(['post_id' => $post->id, 'user_id' => $second->id]);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/likes')->assertOk();
        $this->assertSame(2, $res->json('count'));
        $this->assertCount(2, $res->json('data'));
        $this->assertSame('تاني واحد', $res->json('data.0.name'));
        $this->assertSame('أول واحد', $res->json('data.1.name'));
    }

    public function test_the_post_page_shows_the_faces(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست بيتحب']);
        $fan = User::factory()->create(['name' => 'مروان المعجب']);
        Like::create(['post_id' => $post->id, 'user_id' => $fan->id]);

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('أعجب بالبوست')
            ->assertSee('مروان المعجب');
    }

    public function test_a_post_nobody_liked_shows_no_list_and_still_opens(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست جديد']);

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertDontSee('أعجب بالبوست');

        $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$post->id.'/likes')
            ->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonCount(0, 'data');
    }
}
