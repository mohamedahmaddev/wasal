<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RankedFeedTest extends TestCase
{
    use RefreshDatabase;

    private function like(Post $post, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Like::create(['post_id' => $post->id, 'user_id' => User::factory()->create()->id]);
        }
    }

    public function test_a_fresh_post_with_engagement_from_someone_i_follow_beats_an_old_quiet_one(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();
        $me->following()->attach($friend->id);

        $old = Post::create(['user_id' => $friend->id, 'body' => 'بوست قديم']);
        DB::table('posts')->where('id', $old->id)->update(['created_at' => now()->subDays(12)]);
        $this->like($old, 1);

        $fresh = Post::create(['user_id' => $friend->id, 'body' => 'بوست جديد']);
        $this->like($fresh, 6);
        Comment::create(['post_id' => $fresh->id, 'user_id' => $stranger->id, 'body' => 'تعليق']);

        $boringStranger = Post::create(['user_id' => $stranger->id, 'body' => 'من حد مش متابع']);

        $feed = $this->actingAs($me)->get('/')->assertOk();
        $ids = $feed->viewData('posts')->pluck('id')->all();

        $this->assertSame($fresh->id, $ids[0]);
        $this->assertTrue(in_array($boringStranger->id, $ids, true), 'suggested posts still appear');
        $this->assertTrue(array_search($fresh->id, $ids, true) < array_search($old->id, $ids, true));
    }

    public function test_the_feed_marks_posts_from_people_i_do_not_follow_as_suggested(): void
    {
        $me = User::factory()->create();
        $stranger = User::factory()->create();
        Post::create(['user_id' => $stranger->id, 'body' => 'اقتراح']);

        $posts = $this->actingAs($me)->get('/')->assertOk()->viewData('posts');

        $this->assertTrue((bool) $posts->first()->suggested);
    }

    public function test_no_author_takes_more_than_two_posts_in_a_row(): void
    {
        $me = User::factory()->create();
        $loud = User::factory()->create();
        $quiet = User::factory()->create();
        $me->following()->attach([$loud->id, $quiet->id]);

        foreach (range(1, 5) as $i) {
            $p = Post::create(['user_id' => $loud->id, 'body' => "بوست {$i}"]);
            $this->like($p, 20);
        }
        foreach (range(1, 4) as $i) {
            Post::create(['user_id' => $quiet->id, 'body' => "بوست هادي {$i}"]);
        }

        $ids = $this->actingAs($me)->get('/')->assertOk()->viewData('posts')->pluck('user_id')->all();

        $run = 1;
        for ($i = 1; $i < count($ids); $i++) {
            $run = $ids[$i] === $ids[$i - 1] ? $run + 1 : 1;
            $this->assertLessThanOrEqual(2, $run, 'same author three times in a row');
        }
    }

    public function test_the_latest_toggle_returns_plain_chronological_posts(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $me->following()->attach($friend->id);

        $first = Post::create(['user_id' => $friend->id, 'body' => 'الأول']);
        DB::table('posts')->where('id', $first->id)->update(['created_at' => now()->subHours(3)]);
        $second = Post::create(['user_id' => $friend->id, 'body' => 'التاني']);

        $posts = $this->actingAs($me)->get('/?sort=latest')->assertOk()->viewData('posts');

        $this->assertSame($second->id, $posts->pluck('id')->first());
        $this->assertSame('latest', $this->actingAs($me)->get('/?sort=latest')->viewData('sort'));
    }

    public function test_the_feed_hides_blocked_people_and_paginates(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $me->blockedUsers()->attach($blocked->id);
        Post::create(['user_id' => $blocked->id, 'body' => 'مش عايز أشوفه']);

        $friend = User::factory()->create();
        $me->following()->attach($friend->id);
        foreach (range(1, 12) as $i) {
            Post::create(['user_id' => $friend->id, 'body' => "بوست {$i}"]);
        }

        $page1 = $this->actingAs($me)->get('/')->assertOk()->viewData('posts');
        $this->assertSame(10, $page1->count());
        $this->assertSame(12, $page1->total());

        $page2 = $this->actingAs($me)->get('/?page=2')->assertOk()->viewData('posts');
        $this->assertSame(2, $page2->count());
        $this->assertEmpty(array_intersect(
            $page1->pluck('id')->all(),
            $page2->pluck('id')->all()
        ), 'the same post showed up on both pages');
    }
}
