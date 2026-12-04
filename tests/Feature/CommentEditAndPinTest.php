<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentEditAndPinTest extends TestCase
{
    use RefreshDatabase;

    private function setUpComment(): array
    {
        $author = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $other->id, 'body' => 'بوست']);
        $comment = Comment::create(['user_id' => $author->id, 'post_id' => $post->id, 'body' => 'قديم']);

        return [$author, $other, $post, $comment];
    }

    public function test_author_edits_own_comment_and_it_is_marked_edited(): void
    {
        [$author, , $post, $comment] = $this->setUpComment();

        $res = $this->actingAs($author)->putJson(route('comments.update', $comment), ['body' => 'جديد @'.$author->username])->assertOk();

        $this->assertSame('جديد @'.$author->username, $comment->fresh()->body);
        $this->assertNotNull($comment->fresh()->edited_at);
        $this->assertStringContainsString('جديد', $res->json('html'));

        $html = $this->actingAs($author)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringContainsString('data-comment-edit', $html);
        $this->assertStringContainsString('معدّل', $html);
    }

    public function test_others_and_the_post_owner_cannot_edit_it_and_empty_is_refused(): void
    {
        [$author, $other, , $comment] = $this->setUpComment();

        $this->actingAs($other)->putJson(route('comments.update', $comment), ['body' => 'هاك'])->assertForbidden();
        $this->actingAs($author)->putJson(route('comments.update', $comment), ['body' => ''])->assertStatus(422);
        $this->assertSame('قديم', $comment->fresh()->body);
        $this->assertNull($comment->fresh()->edited_at);
    }

    public function test_a_voice_comment_cannot_be_edited(): void
    {
        [$author, , $post] = $this->setUpComment();
        $voice = Comment::create(['user_id' => $author->id, 'post_id' => $post->id, 'body' => null, 'audio' => 'x.webm']);

        $this->actingAs($author)->putJson(route('comments.update', $voice), ['body' => 'نص'])->assertStatus(422);
    }

    public function test_edit_button_only_on_own_text_comments(): void
    {
        [, $other, $post, $comment] = $this->setUpComment();

        $html = $this->actingAs($other)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('comments.update', $comment), $html);
    }

    public function test_pinning_puts_the_post_first_on_the_profile_with_a_badge_and_only_one_at_a_time(): void
    {
        $me = User::factory()->create();
        $old = Post::create(['user_id' => $me->id, 'body' => 'قديم جدا']);
        $mid = Post::create(['user_id' => $me->id, 'body' => 'وسط']);
        $new = Post::create(['user_id' => $me->id, 'body' => 'جديد جدا']);

        $this->actingAs($me)->postJson(route('posts.pin', $old))->assertOk()->assertJson(['pinned' => true]);
        $html = $this->actingAs($me)->get(route('profile.show', $me))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'جديد جدا'), strpos($html, 'قديم جدا'));
        $this->assertStringContainsString('data-pinned-badge', $html);

        $this->actingAs($me)->postJson(route('posts.pin', $mid))->assertOk();
        $this->assertNull($old->fresh()->pinned_at);
        $this->assertNotNull($mid->fresh()->pinned_at);
        $this->assertSame(1, Post::whereNotNull('pinned_at')->count());

        $this->actingAs($me)->postJson(route('posts.pin', $mid))->assertOk()->assertJson(['pinned' => false]);
        $this->assertSame(0, Post::whereNotNull('pinned_at')->count());
    }

    public function test_only_the_author_can_pin_and_reposts_cannot_be_pinned(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $other->id, 'body' => 'لغيري']);
        $repost = Post::create(['user_id' => $me->id, 'body' => '', 'repost_of_id' => $post->id]);

        $this->actingAs($me)->postJson(route('posts.pin', $post))->assertForbidden();
        $this->actingAs($me)->postJson(route('posts.pin', $repost))->assertForbidden();
    }

    public function test_the_menu_offers_pin_only_on_own_posts_and_no_badge_off_profile(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوستي', 'pinned_at' => now()]);

        $this->actingAs($me)->get(route('feed'))->assertOk()->assertSee('data-pin-url=', false)->assertDontSee('data-pinned-badge', false);
        $this->actingAs(User::factory()->create())->get(route('posts.show', $post))->assertOk()->assertDontSee('data-pin-url=', false);
    }
}
