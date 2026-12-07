<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiReportTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_reports_a_comment_and_keeps_a_snapshot(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $other->id, 'body' => 'بوست']);
        $comment = Comment::create(['user_id' => $other->id, 'post_id' => $post->id, 'body' => 'كلام وحش']);

        $this->withHeaders($this->headers($me))
            ->postJson('/api/v1/comments/'.$comment->id.'/report', ['category' => 'harassment'])
            ->assertOk()
            ->assertJsonPath('reported', true);

        $report = Report::firstOrFail();
        $this->assertSame($comment->id, $report->comment_id);
        $this->assertSame('comment', $report->target_type);
        $this->assertSame('harassment', $report->category);
        $this->assertSame('كلام وحش', $report->snapshot);

        // Asking twice does not stack the queue up.
        $this->withHeaders($this->headers($me))
            ->postJson('/api/v1/comments/'.$comment->id.'/report', ['category' => 'harassment'])
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, Report::count());
    }

    public function test_the_app_reports_an_account(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'fakeguy']);

        $this->withHeaders($this->headers($me))
            ->postJson('/api/v1/users/'.$other->username.'/report', ['category' => 'fake'])
            ->assertOk()
            ->assertJsonPath('reported', true);

        $report = Report::firstOrFail();
        $this->assertSame($other->id, $report->reported_id);
        $this->assertSame('user', $report->target_type);
        $this->assertNull($report->post_id);
        $this->assertNull($report->comment_id);
    }

    public function test_nobody_reports_themselves(): void
    {
        $me = User::factory()->create(['username' => 'me_myself']);

        $this->withHeaders($this->headers($me))
            ->postJson('/api/v1/users/me_myself/report', ['category' => 'other'])
            ->assertStatus(422);

        $this->assertSame(0, Report::count());
    }
}
