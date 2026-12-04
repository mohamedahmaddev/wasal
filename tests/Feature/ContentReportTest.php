<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentReportTest extends TestCase
{
    use RefreshDatabase;

    private function thread(): array
    {
        $author = User::factory()->create();
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست مخالف']);
        $comment = Comment::create(['user_id' => $author->id, 'post_id' => $post->id, 'body' => 'تعليق مخالف']);

        return [$author, $me, $post, $comment];
    }

    public function test_a_post_can_be_reported_with_a_reason_choice(): void
    {
        [$author, $me, $post] = $this->thread();

        $this->actingAs($me)->postJson(route('posts.report', $post), ['category' => 'spam', 'reason' => 'إعلان'])->assertOk();

        $r = Report::first();
        $this->assertSame($post->id, $r->post_id);
        $this->assertNull($r->comment_id);
        $this->assertSame($author->id, $r->reported_id);
        $this->assertSame('spam', $r->category);
        $this->assertSame('post', $r->targetType());
    }

    public function test_a_comment_can_be_reported(): void
    {
        [, $me, $post, $comment] = $this->thread();

        $this->actingAs($me)->postJson(route('comments.report', $comment), ['category' => 'harassment'])->assertOk();

        $r = Report::first();
        $this->assertSame($comment->id, $r->comment_id);
        $this->assertSame($post->id, $r->post_id);
        $this->assertSame('comment', $r->targetType());
    }

    public function test_reporting_the_same_thing_twice_is_refused_but_other_things_are_fine(): void
    {
        [, $me, $post, $comment] = $this->thread();

        $this->actingAs($me)->postJson(route('posts.report', $post), ['category' => 'spam'])->assertOk();
        $this->actingAs($me)->postJson(route('posts.report', $post), ['category' => 'hate'])->assertStatus(409)->assertJson(['duplicate' => true]);
        $this->actingAs($me)->postJson(route('comments.report', $comment), ['category' => 'spam'])->assertOk();

        $this->assertSame(2, Report::count());
    }

    public function test_you_cannot_report_yourself_or_send_an_unknown_reason_or_nothing(): void
    {
        [$author, $me, $post] = $this->thread();

        $this->actingAs($author)->postJson(route('posts.report', $post), ['category' => 'spam'])->assertStatus(422);
        $this->actingAs($me)->postJson(route('posts.report', $post), ['category' => 'bogus'])->assertStatus(422);
        $this->actingAs($me)->postJson(route('posts.report', $post), [])->assertStatus(422);
        $this->assertSame(0, Report::count());
    }

    public function test_an_account_report_still_works_and_is_deduplicated(): void
    {
        [$author, $me] = $this->thread();

        $this->actingAs($me)->postJson(route('users.report', $author), ['category' => 'fake'])->assertOk();
        $this->actingAs($me)->postJson(route('users.report', $author), ['category' => 'fake'])->assertStatus(409);

        $this->assertSame('user', Report::first()->targetType());
    }

    public function test_the_admin_sees_type_reason_and_a_link_to_the_content(): void
    {
        [, $me, $post, $comment] = $this->thread();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($me)->postJson(route('posts.report', $post), ['category' => 'spam'])->assertOk();
        $this->actingAs($me)->postJson(route('comments.report', $comment), ['category' => 'violence', 'reason' => 'تهديد'])->assertOk();

        $html = $this->actingAs($admin)->get(route('admin.reports'))->assertOk()->getContent();

        $this->assertStringContainsString('بوست', $html);
        $this->assertStringContainsString('تعليق', $html);
        $this->assertStringContainsString('بوست مخالف', $html);
        $this->assertStringContainsString('تعليق مخالف', $html);
        $this->assertStringContainsString('سبام أو إعلانات', $html);
        $this->assertStringContainsString('عنف أو تهديد', $html);
        $this->assertSame(2, substr_count($html, 'data-report-target'));
        $this->assertStringContainsString(route('posts.show', $post), $html);
    }

    public function test_deleted_content_is_marked_in_the_admin_list(): void
    {
        [, $me, $post] = $this->thread();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($me)->postJson(route('posts.report', $post), ['category' => 'spam'])->assertOk();
        $post->delete();

        $this->actingAs($admin)->get(route('admin.reports'))->assertOk()->assertSee('المحتوى اتمسح.')->assertSee('بوست مخالف');
        $this->assertSame(1, Report::count());
    }

    public function test_menu_and_comment_expose_the_report_hooks_but_not_on_your_own_post(): void
    {
        [$author, $me, $post] = $this->thread();

        $mine = $this->actingAs($me)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringContainsString('data-report-url="'.route('posts.report', $post).'"', $mine);
        $this->assertStringContainsString('data-report-open', $mine);
        $this->assertStringContainsString('function openReportSheet', $mine);

        $own = $this->actingAs($author)->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-report-url="'.route('posts.report', $post).'"', $own);
    }
}
