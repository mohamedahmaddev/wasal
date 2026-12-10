<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Comment;
use App\Models\Group;
use App\Models\MutedWord;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /mentions: everywhere someone wrote @my_name, in one list.
 *
 * The bell already rings for a mention, but a busy account loses it in an hour.
 * The page keeps the name somewhere it can be found again.
 */
class MentionsInboxTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_a_post_that_names_me_is_on_the_page(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $author = User::factory()->create(['name' => 'منة']);

        Post::create(['user_id' => $author->id, 'body' => 'قولت لـ @sara_ahmed تيجي معانا بكرة']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('الإشارات')
            ->assertSee('ذكرك في بوست')
            ->assertSee('منة');
    }

    public function test_a_comment_that_names_me_is_on_the_page(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $author = User::factory()->create(['name' => 'منة']);
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست عادي']);
        Comment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'رأيك إيه يا @sara_ahmed؟']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('ذكرك في تعليق');
    }

    public function test_newest_first_and_posts_and_comments_together(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $author = User::factory()->create(['name' => 'منة']);
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست قديم @sara_ahmed']);
        $post->forceFill(['created_at' => now()->subDays(2)])->save();

        Comment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'تعليق جديد @sara_ahmed']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSeeInOrder(['ذكرك في تعليق', 'ذكرك في بوست']);
    }

    public function test_a_name_that_only_looks_like_mine_is_left_out(): void
    {
        $me = User::factory()->create(['username' => 'sara']);
        $author = User::factory()->create();

        Post::create(['user_id' => $author->id, 'body' => 'كلام لـ @sara_ahmed بس']);
        Post::create(['user_id' => $author->id, 'body' => 'وكمان @sara.']);

        $html = $this->actingAs($me)->get('/mentions')->assertOk()->getContent();

        // The long name belongs to someone else, so only the second post counts.
        $this->assertStringContainsString('وكمان', $html);
        $this->assertStringNotContainsString('sara_ahmed بس', $html);
    }

    public function test_my_own_mention_of_myself_is_not_news(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        Post::create(['user_id' => $me->id, 'body' => 'أنا @sara_ahmed وبكتب عن نفسي']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('محدش ذكرك لسه.');
    }

    public function test_a_blocked_account_cannot_reach_me_even_by_name(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $author = User::factory()->create();
        Post::create(['user_id' => $author->id, 'body' => 'بوست @sara_ahmed']);

        $me->blockedUsers()->attach($author->id);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('محدش ذكرك لسه.');
    }

    public function test_a_private_group_i_am_not_in_stays_private(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'جروب مقفول', 'slug' => 'closed-group', 'privacy' => 'private', 'owner_id' => $owner->id]);
        Post::create(['user_id' => $owner->id, 'group_id' => $group->id, 'body' => 'كلام جوه الجروب @sara_ahmed']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('محدش ذكرك لسه.');

        // Once I am in the group, the mention is mine to read.
        $group->members()->attach($me->id, ['role' => 'member']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('كلام جوه الجروب');
    }

    public function test_a_muted_word_keeps_the_row_out(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $author = User::factory()->create();
        Post::create(['user_id' => $author->id, 'body' => 'كورة وماتش @sara_ahmed']);
        MutedWord::create(['user_id' => $me->id, 'word' => 'كورة']);

        $this->actingAs($me)->get('/mentions')
            ->assertOk()
            ->assertSee('محدش ذكرك لسه.');
    }

    public function test_the_api_returns_the_same_rows(): void
    {
        $me = User::factory()->create(['username' => 'sara_ahmed']);
        $author = User::factory()->create(['name' => 'منة']);
        $post = Post::create(['user_id' => $author->id, 'body' => 'يا @sara_ahmed شوفي ده']);

        $rows = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/me/mentions')->assertOk()->json();

        $this->assertSame('post', $rows['data'][0]['kind']);
        $this->assertSame($post->id, $rows['data'][0]['post_id']);
        $this->assertSame($author->username, $rows['data'][0]['author']['username']);
        $this->assertSame('منة', $rows['data'][0]['author']['name']);
        $this->assertFalse($rows['has_more']);
    }
}
