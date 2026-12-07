<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentReactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reaction_on_a_comment_shows_and_toggles_off(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create(['name' => 'منى حسن', 'username' => 'mona']);
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست للتعليقات']);
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'تعليق جميل']);

        // Reacting lands back on the page with the chip counted once.
        $this->actingAs($me)
            ->post(route('comments.react', $comment), ['emoji' => '❤️'])
            ->assertRedirect();

        $this->assertDatabaseHas('reactions', [
            'user_id' => $me->id,
            'reactable_id' => $comment->id,
            'emoji' => '❤️',
        ]);

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('❤️ 1');

        // A second tap on the same emoji takes it back.
        $this->actingAs($me)->post(route('comments.react', $comment), ['emoji' => '❤️'])->assertRedirect();
        $this->assertDatabaseMissing('reactions', ['user_id' => $me->id, 'reactable_id' => $comment->id]);

        // Switching emoji replaces instead of stacking.
        $this->actingAs($me)->post(route('comments.react', $comment), ['emoji' => '👏'])->assertRedirect();
        $this->actingAs($me)->post(route('comments.react', $comment), ['emoji' => '😂'])->assertRedirect();
        $this->assertSame(1, $comment->reactions()->where('user_id', $me->id)->count());
        $this->assertDatabaseHas('reactions', ['user_id' => $me->id, 'reactable_id' => $comment->id, 'emoji' => '😂']);
    }

    public function test_guests_cannot_react(): void
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'تعليق']);

        $this->post(route('comments.react', $comment), ['emoji' => '❤️'])->assertRedirect(route('login'));
        $this->assertSame(0, $comment->reactions()->count());
    }
}
