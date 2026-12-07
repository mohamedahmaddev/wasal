<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentSortTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_thread_can_be_read_oldest_newest_or_by_reactions(): void
    {
        $owner = User::factory()->create(['username' => 'sort_owner']);
        $guest = User::factory()->create(['username' => 'sort_guest']);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست للترتيب']);
        $old = Comment::create(['post_id' => $post->id, 'user_id' => $guest->id, 'body' => 'أول تعليق']);
        $mid = Comment::create(['post_id' => $post->id, 'user_id' => $guest->id, 'body' => 'تاني تعليق']);
        $new = Comment::create(['post_id' => $post->id, 'user_id' => $guest->id, 'body' => 'تالت تعليق']);

        // The middle comment carries the most reactions.
        foreach ([$guest, $owner] as $user) {
            $mid->reactions()->create(['user_id' => $user->id, 'emoji' => '❤️']);
        }

        $order = function (string $query) use ($post, $guest): array {
            $html = $this->actingAs($guest)->get(route('posts.show', $post).$query)->assertOk()->getContent();

            return [
                mb_strpos($html, 'أول تعليق'),
                mb_strpos($html, 'تاني تعليق'),
                mb_strpos($html, 'تالت تعليق'),
            ];
        };

        [$a, $b, $c] = $order('');
        $this->assertTrue($a < $b && $b < $c, 'oldest first by default');

        [$a, $b, $c] = $order('?sort=newest');
        $this->assertTrue($c < $b && $b < $a, 'newest first when asked');

        [$a, $b, $c] = $order('?sort=relevant');
        $this->assertTrue($b < $a && $b < $c, 'the comment with the most reactions leads');

        // A pinned comment still leads whatever the sort is.
        $old->update(['pinned_at' => now()]);
        [$a, $b, $c] = $order('?sort=newest');
        $this->assertTrue($a < $b && $a < $c, 'pinned comment stays on top');
    }
}
