<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A post can ask a question with a few answers, and people vote on it. */
class PostPollTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<int, string>  $options */
    private function postWithPoll(User $author, array $options = ['أحمر', 'أزرق']): Post
    {
        $this->actingAs($author)
            ->post(route('posts.store'), ['body' => 'إيه أحسن لون؟', 'poll_options' => $options])
            ->assertRedirect();

        return Post::latest('id')->firstOrFail();
    }

    public function test_a_post_can_carry_a_poll_with_its_answers(): void
    {
        $author = User::factory()->create(['username' => 'poll_author']);
        $post = $this->postWithPoll($author, ['أحمر', 'أزرق', '']);

        $this->assertNotNull($post->poll);
        $this->assertSame(['أحمر', 'أزرق'], $post->poll->options->pluck('label')->all());
    }

    public function test_one_answer_is_not_a_poll(): void
    {
        $author = User::factory()->create(['username' => 'poll_one']);
        $post = $this->postWithPoll($author, ['أحمر']);

        $this->assertNull($post->poll);
    }

    public function test_a_member_votes_and_sees_the_count(): void
    {
        $author = User::factory()->create(['username' => 'poll_owner']);
        $voter = User::factory()->create(['username' => 'poll_voter']);
        $post = $this->postWithPoll($author);
        $option = $post->poll->options->first();

        $this->actingAs($voter)
            ->post(route('posts.poll.vote', $post), ['option' => $option->id])
            ->assertRedirect();

        $poll = $post->poll->fresh();
        $this->assertSame(1, $poll->totalVotes());
        $this->assertSame($option->id, $poll->optionOf($voter));

        $this->actingAs($voter)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('100%')
            ->assertSee('تقدر تغيّر صوتك')
            ->assertSee('صوت واحد');
    }

    public function test_voting_again_moves_the_vote_instead_of_adding_one(): void
    {
        $author = User::factory()->create(['username' => 'poll_owner2']);
        $voter = User::factory()->create(['username' => 'poll_voter2']);
        $post = $this->postWithPoll($author);
        [$first, $second] = $post->poll->options->all();

        $this->actingAs($voter)->post(route('posts.poll.vote', $post), ['option' => $first->id]);
        $this->actingAs($voter)->post(route('posts.poll.vote', $post), ['option' => $second->id]);

        $poll = $post->poll->fresh();
        $this->assertSame(1, $poll->totalVotes());
        $this->assertSame($second->id, $poll->optionOf($voter));
    }

    public function test_a_closed_poll_takes_no_votes(): void
    {
        $author = User::factory()->create(['username' => 'poll_owner3']);
        $voter = User::factory()->create(['username' => 'poll_voter3']);
        $post = $this->postWithPoll($author);

        $post->poll->update(['ends_at' => now()->subMinute()]);

        $this->actingAs($voter)
            ->post(route('posts.poll.vote', $post), ['option' => $post->poll->options->first()->id])
            ->assertForbidden();

        $this->assertSame(0, $post->poll->fresh()->totalVotes());
    }

    public function test_a_guest_sees_the_results_but_gets_no_vote_buttons(): void
    {
        $author = User::factory()->create(['username' => 'poll_owner4']);
        $voter = User::factory()->create(['username' => 'poll_voter4']);
        $post = $this->postWithPoll($author);
        $option = $post->poll->options->first();

        $this->actingAs($voter)->post(route('posts.poll.vote', $post), ['option' => $option->id]);

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('أحمر')
            ->assertDontSee(route('posts.poll.vote', $post));
    }

    public function test_the_app_votes_through_the_api(): void
    {
        $author = User::factory()->create(['username' => 'poll_owner5']);
        $voter = User::factory()->create(['username' => 'poll_voter5']);
        $post = $this->postWithPoll($author);
        $option = $post->poll->options->first();
        [, $plain] = ApiToken::issue($voter);

        $this->postJson("/api/v1/posts/{$post->id}/poll/vote", ['option' => $option->id], [
            'Authorization' => 'Bearer '.$plain,
        ])
            ->assertOk()
            ->assertJsonPath('data.total_votes', 1)
            ->assertJsonPath('data.my_option', $option->id)
            ->assertJsonPath('data.options.0.percent', 100);
    }

    public function test_a_group_post_can_ask_a_question(): void
    {
        $owner = User::factory()->create(['username' => 'poll_group_owner']);
        $group = \App\Models\Group::create([
            'name' => 'استطلاعات',
            'slug' => 'poll-group',
            'privacy' => 'public',
            'owner_id' => $owner->id,
        ]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($owner)
            ->post(route('groups.posts.store', $group), [
                'body' => 'إيه أحسن وقت؟',
                'poll_options' => ['الصبح', 'بالليل'],
            ])
            ->assertRedirect();

        $post = Post::latest('id')->firstOrFail();
        $this->assertSame(['الصبح', 'بالليل'], $post->poll->options->pluck('label')->all());
    }

    public function test_a_page_post_can_ask_a_question(): void
    {
        $owner = User::factory()->create(['username' => 'poll_page_owner']);
        $page = \App\Models\Page::create([
            'name' => 'وصال نيوز',
            'slug' => 'poll-page',
            'category' => 'general',
            'owner_id' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->post(route('pages.posts.store', $page), [
                'body' => 'ننشر إيه بكرة؟',
                'poll_options' => ['خبر', 'فيديو', ''],
            ])
            ->assertRedirect();

        $post = Post::latest('id')->firstOrFail();
        $this->assertSame(['خبر', 'فيديو'], $post->poll->options->pluck('label')->all());
    }

    public function test_an_outsider_cannot_vote_in_a_closed_group_poll(): void
    {
        $owner = User::factory()->create(['username' => 'poll_closed_owner']);
        $group = \App\Models\Group::create([
            'name' => 'جروب مقفول',
            'slug' => 'poll-closed-group',
            'privacy' => 'private',
            'owner_id' => $owner->id,
        ]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($owner)
            ->post(route('groups.posts.store', $group), [
                'body' => 'مين جاي؟',
                'poll_options' => ['أنا', 'مش جاي'],
            ])
            ->assertRedirect();

        $post = Post::latest('id')->firstOrFail();
        $option = $post->poll->options->first();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->post(route('posts.poll.vote', $post), ['option' => $option->id])
            ->assertForbidden();

        $this->assertSame(0, $post->poll->votes()->count());
    }
}
