<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A shared link opens for someone who is not signed in, and the preview shows
 * what was shared instead of the login page.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_can_read_a_shared_post(): void
    {
        $owner = User::factory()->create(['username' => 'pub_owner', 'name' => 'صاحب البوست']);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست بيتشير مع الناس']);

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('بوست بيتشير مع الناس')
            ->assertSee('og:title', false)
            ->assertSee(route('register'), false);
    }

    public function test_a_guest_can_read_a_profile(): void
    {
        $owner = User::factory()->create(['username' => 'pub_profile', 'name' => 'حد مش مسجل']);
        Post::create(['user_id' => $owner->id, 'body' => 'بوست على البروفايل']);

        $this->get(route('profile.show', $owner))
            ->assertOk()
            ->assertSee('حد مش مسجل')
            ->assertSee('بوست على البروفايل')
            ->assertSee('og:title', false);
    }

    public function test_a_guest_is_offered_a_way_in(): void
    {
        $owner = User::factory()->create(['username' => 'pub_join']);

        $this->get(route('profile.show', $owner))
            ->assertOk()
            ->assertSee(route('register'), false)
            ->assertSee(route('login'), false);
    }

    public function test_the_like_and_comment_forms_are_not_drawn_for_a_guest(): void
    {
        $owner = User::factory()->create(['username' => 'pub_actions']);
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست للأزرار']);

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertDontSee(route('posts.like', $post), false)
            ->assertDontSee(route('posts.comments.store', $post), false);
    }

    public function test_a_signed_in_user_still_gets_the_full_page(): void
    {
        $me = User::factory()->create(['username' => 'pub_me']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست لصاحبه']);

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee(route('posts.like', $post), false);
    }
}
