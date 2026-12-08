<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reposting from the phone: the one social action the app never had. */
class ApiRepostTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_reposts_and_takes_it_back(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست يستاهل إعادة نشر']);
        $h = $this->headers($me);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$post->id.'/repost')
            ->assertOk()->assertJsonPath('reposted', true)->assertJsonPath('count', 1);

        $this->assertDatabaseHas('posts', ['user_id' => $me->id, 'repost_of_id' => $post->id]);

        // The feed carries the repost with the post it quotes inside it.
        $feed = collect($this->withHeaders($h)->getJson('/api/v1/feed')->assertOk()->json('data'));
        $row = $feed->firstWhere('repost_of_id', $post->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['reposted_by_me']);
        $this->assertSame('بوست يستاهل إعادة نشر', $row['repost_of']['body']);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$post->id.'/repost')
            ->assertOk()->assertJsonPath('reposted', false)->assertJsonPath('count', 0);
        $this->assertSame(0, Post::where('repost_of_id', $post->id)->count());
    }

    public function test_a_caption_turns_the_repost_into_a_quote(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'الكلام الأصلي']);

        $this->withHeaders($this->headers($me))->postJson('/api/v1/posts/'.$post->id.'/repost', ['body' => 'شوفوا الكلام ده'])
            ->assertOk()->assertJsonPath('reposted', true);

        $quote = Post::where('repost_of_id', $post->id)->firstOrFail();
        $this->assertSame('شوفوا الكلام ده', $quote->body);

        $this->withHeaders($this->headers($me))->getJson('/api/v1/posts/'.$quote->id)
            ->assertOk()
            ->assertJsonPath('data.body', 'شوفوا الكلام ده')
            ->assertJsonPath('data.repost_of.body', 'الكلام الأصلي');
    }

    public function test_my_own_post_cannot_be_reposted(): void
    {
        $me = User::factory()->create();
        $mine = Post::create(['user_id' => $me->id, 'body' => 'بتاعي']);

        $this->withHeaders($this->headers($me))->postJson('/api/v1/posts/'.$mine->id.'/repost')->assertStatus(422);
        $this->assertSame(0, Post::where('repost_of_id', $mine->id)->count());
    }

    public function test_a_stranger_cannot_repost(): void
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'كلام']);

        $this->postJson('/api/v1/posts/'.$post->id.'/repost')->assertUnauthorized();
        $this->assertSame(0, Post::where('repost_of_id', $post->id)->count());
    }
}
