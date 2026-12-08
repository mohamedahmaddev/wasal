<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A share button sits in the row of actions, one tap from the post link. */
class PostShareButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_post_offers_a_share_button_with_its_own_link(): void
    {
        $user = User::factory()->create();
        $post = Post::create(['user_id' => $user->id, 'body' => "بوست للشير\nعلى سطرين"]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('data-share-url="'.route('posts.show', $post).'"', false)
            ->assertSee('data-share-title="بوست للشير على سطرين"', false)
            ->assertSee('aria-label="شارك البوست"', false);
    }

    public function test_a_post_with_no_words_still_has_a_title_to_share(): void
    {
        $user = User::factory()->create();
        $post = Post::create(['user_id' => $user->id, 'body' => '']);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('data-share-title="بوست على وصال"', false);
    }

    public function test_the_icon_only_buttons_say_what_they_do(): void
    {
        $user = User::factory()->create();
        Post::create(['user_id' => $user->id, 'body' => 'بوست للاختبار']);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('aria-label="إعجاب"', false)
            ->assertSee('aria-label="تعليق"', false)
            ->assertSee('aria-label="شارك البوست"', false);
    }
}
