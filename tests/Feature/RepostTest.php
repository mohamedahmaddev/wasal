<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepostTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_repost_can_carry_a_caption(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'البوست الأصلي']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/repost", ['body' => 'تعليقي على البوست'])
            ->assertOk()
            ->assertJsonPath('reposted', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('message', 'تمت إعادة النشر 🔁');

        $repost = Post::where('user_id', $me->id)->where('repost_of_id', $post->id)->first();
        $this->assertNotNull($repost);
        $this->assertSame('تعليقي على البوست', $repost->body);
    }

    public function test_a_repost_without_a_caption_still_works(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/repost")
            ->assertOk()
            ->assertJsonPath('reposted', true);

        $this->assertSame('', Post::where('user_id', $me->id)->value('body'));
    }

    public function test_pressing_repost_again_undoes_it(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/repost")->assertOk();
        $this->actingAs($me)->postJson("/posts/{$post->id}/repost")
            ->assertOk()
            ->assertJsonPath('reposted', false)
            ->assertJsonPath('count', 0)
            ->assertJsonPath('message', 'شيلت الريبوست.');

        $this->assertSame(0, Post::where('user_id', $me->id)->where('repost_of_id', $post->id)->count());
    }

    public function test_a_caption_longer_than_500_is_refused(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => User::factory()->create()->id, 'body' => 'x']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/repost", ['body' => str_repeat('ا', 501)])
            ->assertStatus(422);
    }
}
