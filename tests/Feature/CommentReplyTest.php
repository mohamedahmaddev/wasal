<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentReplyTest extends TestCase
{
    use RefreshDatabase;

    private function setUpThread(): array
    {
        $owner = User::factory()->create();
        $author = User::factory()->create();
        $replier = User::factory()->create();
        $post = Post::create(["user_id" => $owner->id, "body" => "بوست"]);
        $comment = Comment::create(['user_id' => $author->id, 'post_id' => $post->id, 'body' => 'تعليق أول']);

        return [$owner, $author, $replier, $post, $comment];
    }

    public function test_a_reply_is_stored_under_the_comment_and_rendered_nested(): void
    {
        [$owner, $author, $replier, $post, $comment] = $this->setUpThread();

        $res = $this->actingAs($replier)->postJson(route('posts.comments.store', $post), ['body' => 'ردي', 'parent_id' => $comment->id])->assertOk();

        $reply = Comment::latest('id')->first();
        $this->assertSame($comment->id, $reply->parent_id);
        $this->assertStringContainsString('ردي', $res->json('html'));
        $this->assertSame(2, $res->json('count'));

        $html = $this->actingAs($owner)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringContainsString('data-replies', $html);
        $this->assertStringContainsString('ردي', $html);
        $this->assertStringContainsString('data-reply-btn', $html);
    }

    public function test_the_comment_author_is_notified_of_a_reply_and_the_owner_of_the_comment(): void
    {
        [$owner, $author, $replier, $post, $comment] = $this->setUpThread();

        $this->actingAs($replier)->postJson(route('posts.comments.store', $post), ['body' => 'ردي', 'parent_id' => $comment->id])->assertOk();

        $this->assertTrue($author->notifications()->get()->contains(fn ($n) => str_contains($n->data['message'], 'رد على تعليقك')));
        $this->assertTrue($owner->notifications()->get()->contains(fn ($n) => str_contains($n->data['message'], 'علّق على البوست')));
    }

    public function test_no_notification_for_replying_to_yourself(): void
    {
        [$owner, $author, , $post, $comment] = $this->setUpThread();

        $this->actingAs($author)->postJson(route('posts.comments.store', $post), ['body' => 'تكملة', 'parent_id' => $comment->id])->assertOk();

        $this->assertSame(0, $author->notifications()->count());
    }

    public function test_a_reply_to_a_reply_threads_under_that_reply_and_names_the_person(): void
    {
        [$owner, $author, $replier, $post, $comment] = $this->setUpThread();
        $first = Comment::create(['user_id' => $replier->id, 'post_id' => $post->id, 'parent_id' => $comment->id, 'body' => 'رد']);

        $this->actingAs($author)->postJson(route('posts.comments.store', $post), ['body' => 'شكرا', 'parent_id' => $first->id])->assertOk();

        $deep = Comment::latest('id')->first();
        $this->assertSame($first->id, $deep->parent_id);
        $this->assertStringStartsWith('@'.$replier->username.' ', $deep->body);

        // The page draws the third level under the second, not flattened onto the first.
        $html = $this->actingAs($owner)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringContainsString('data-depth="2"', $html);
        $this->assertStringContainsString('شكرا', $html);
    }

    public function test_deleting_a_middle_comment_takes_the_whole_branch_below_it(): void
    {
        [$owner, $author, $replier, $post, $comment] = $this->setUpThread();
        $first = Comment::create(['user_id' => $replier->id, 'post_id' => $post->id, 'parent_id' => $comment->id, 'body' => 'رد']);
        $second = Comment::create(['user_id' => $author->id, 'post_id' => $post->id, 'parent_id' => $first->id, 'body' => 'رد على الرد']);

        $this->actingAs($replier)->deleteJson(route('comments.destroy', $first))->assertOk();

        $this->assertNull(Comment::find($second->id));
        $this->assertNotNull(Comment::find($comment->id));
    }

    public function test_a_parent_from_another_post_is_refused(): void
    {
        [, , $replier, $post] = $this->setUpThread();
        $other = Comment::create(['user_id' => $replier->id, 'post_id' => Post::create(["user_id" => User::factory()->create()->id, "body" => "آخر"])->id, 'body' => 'x']);

        $this->actingAs($replier)->postJson(route('posts.comments.store', $post), ['body' => 'ردي', 'parent_id' => $other->id])->assertStatus(422);
    }

    public function test_deleting_a_comment_removes_its_replies_and_the_count_follows(): void
    {
        [$owner, , $replier, $post, $comment] = $this->setUpThread();
        Comment::create(['user_id' => $replier->id, 'post_id' => $post->id, 'parent_id' => $comment->id, 'body' => 'رد']);

        $res = $this->actingAs($owner)->deleteJson(route('comments.destroy', $comment))->assertOk();

        $this->assertSame(0, Comment::count());
        $this->assertSame(0, $res->json('count'));
    }

    public function test_replies_show_in_the_feed_card_only_under_their_parent_and_do_not_count_as_top_comments(): void
    {
        [$owner, , $replier, $post, $comment] = $this->setUpThread();
        Comment::create(['user_id' => $replier->id, 'post_id' => $post->id, 'parent_id' => $comment->id, 'body' => 'ردّ-فريد']);

        $html = $this->actingAs($owner)->get(route('feed'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'ردّ-فريد'));
    }
}
