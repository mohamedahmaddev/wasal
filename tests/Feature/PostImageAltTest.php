<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The picture carries the words with it, so a screen reader has something to say. */
class PostImageAltTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_post_image_carries_the_words_as_alt_text(): void
    {
        $user = User::factory()->create();
        Post::create(['user_id' => $user->id, 'body' => 'صورة النيل في الفجر', 'image' => 'posts/nile.jpg']);

        $this->actingAs($user)->get('/')->assertOk()->assertSee('alt="صورة النيل في الفجر"', false);
    }

    public function test_an_image_with_no_words_gets_a_named_alt(): void
    {
        $user = User::factory()->create(['name' => 'مريم تجربة']);
        Post::create(['user_id' => $user->id, 'body' => '', 'image' => 'posts/quiet.jpg']);

        $this->actingAs($user)->get('/')->assertOk()->assertSee('alt="صورة من مريم تجربة"', false);
    }

    public function test_line_breaks_in_the_words_become_spaces(): void
    {
        $user = User::factory()->create();
        Post::create(['user_id' => $user->id, 'body' => "سطر أول\nسطر تاني", 'image' => 'posts/two.jpg']);

        $this->actingAs($user)->get('/')->assertOk()->assertSee('alt="سطر أول سطر تاني"', false);
    }
}
