<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepostShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_repost_shows_on_the_reposters_profile(): void
    {
        $author = User::factory()->create(['username' => 'auth_x']);
        $me = User::factory()->create(['username' => 'rep_x', 'name' => 'سارة أحمد']);
        $orig = Post::create(['user_id' => $author->id, 'body' => 'الأصل الفريد']);
        $this->actingAs($me)->post(route('posts.repost', $orig))->assertRedirect();

        $this->actingAs($me)->get(route('profile.show', $me))->assertOk()->assertSee('الأصل الفريد');
    }

    public function test_the_repost_header_has_avatar_full_name_and_repost_time(): void
    {
        $author = User::factory()->create();
        $me = User::factory()->create(['name' => 'سارة أحمد علي الكبير']);
        $orig = Post::create(['user_id' => $author->id, 'body' => 'قديم']);
        $orig->forceFill(['created_at' => now()->subDays(30)])->save();
        $this->actingAs($me)->post(route('posts.repost', $orig));

        $html = $this->actingAs($me)->get(route('profile.show', $me))->assertOk()
            ->assertSee('سارة أحمد علي الكبير')
            ->assertSee('data-repost-header', false)
            ->getContent();

        $this->assertStringContainsString(e($me->avatarUrl()), $html);

        // The header carries the repost's own time (just now), not the 30-day-old original's.
        preg_match('/data-repost-header.*?<\/a>/su', $html, $m);
        $this->assertStringNotContainsString('شهر', $m[0]);
        $this->assertStringContainsString('·', $m[0]);
    }
}
