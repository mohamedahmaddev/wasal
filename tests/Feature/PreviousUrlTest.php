<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A background poll must never become the page the user is sent back to.
 *
 * The call page polls its pending calls every few seconds. That GET used to be
 * remembered as the previous page, so the next like, comment or language
 * switch dropped the user on {"calls":[]} instead of their feed.
 */
class PreviousUrlTest extends TestCase
{
    use RefreshDatabase;

    private function poll(User $user): void
    {
        // Same request the browser sends: JSON wanted, no XHR header.
        $this->actingAs($user)->get('/calls/pending', ['Accept' => 'application/json'])->assertOk();
    }

    public function test_a_poll_does_not_take_over_the_page_you_came_from(): void
    {
        $user = User::factory()->create(['username' => 'poll_user']);
        $post = Post::create(['user_id' => $user->id, 'body' => 'بوست للرجوع']);

        $this->actingAs($user)->get('/')->assertOk();
        $this->poll($user);

        $this->actingAs($user)->post(route('posts.like', $post))
            ->assertRedirect(url('/'));
    }

    public function test_the_language_switch_returns_to_the_page_you_were_reading(): void
    {
        $user = User::factory()->create(['username' => 'lang_user']);

        $this->actingAs($user)->get('/lang/en', ['Referer' => url('/explore')])
            ->assertRedirect(url('/explore'));
    }

    public function test_the_language_switch_never_sends_you_to_a_poll_endpoint(): void
    {
        $user = User::factory()->create(['username' => 'lang_poll']);

        $this->actingAs($user)->get('/lang/en', ['Referer' => url('/calls/pending')])
            ->assertRedirect(url('/'));
    }

    public function test_the_language_switch_without_a_referer_goes_home(): void
    {
        $user = User::factory()->create(['username' => 'lang_home']);

        $this->actingAs($user)->get('/lang/ar')->assertRedirect(url('/'));
    }

    public function test_the_poll_still_answers_json(): void
    {
        $user = User::factory()->create(['username' => 'poll_json']);

        $this->actingAs($user)->get('/calls/pending', ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('calls', []);
    }
}
