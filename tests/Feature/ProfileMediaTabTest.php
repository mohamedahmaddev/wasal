<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The profile has two views: what they wrote, and the pictures they posted. */
class ProfileMediaTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_media_tab_shows_a_grid_instead_of_the_posts(): void
    {
        $owner = User::factory()->create();
        Post::create(['user_id' => $owner->id, 'body' => 'TEXTONLY post']);
        Post::create(['user_id' => $owner->id, 'body' => 'WITHPIC post', 'image' => 'posts/a.jpg']);
        $me = User::factory()->create();

        $this->actingAs($me)->get('/@'.$owner->username)
            ->assertOk()
            ->assertSee('TEXTONLY post')
            ->assertSee('WITHPIC post');

        $this->actingAs($me)->get('/@'.$owner->username.'?tab=media')
            ->assertOk()
            ->assertSee('data-media-grid', false)
            ->assertDontSee('TEXTONLY post')
            ->assertDontSee('WITHPIC post');
    }

    public function test_an_unknown_tab_falls_back_to_the_posts(): void
    {
        $owner = User::factory()->create();
        Post::create(['user_id' => $owner->id, 'body' => 'TEXTONLY post']);
        $me = User::factory()->create();

        $this->actingAs($me)->get('/@'.$owner->username.'?tab=nonsense')
            ->assertOk()
            ->assertSee('TEXTONLY post')
            ->assertDontSee('data-media-grid', false);
    }

    public function test_an_account_with_no_pictures_says_so(): void
    {
        $owner = User::factory()->create();
        Post::create(['user_id' => $owner->id, 'body' => 'TEXTONLY post']);
        $me = User::factory()->create();

        $this->actingAs($me)->get('/@'.$owner->username.'?tab=media')
            ->assertOk()
            ->assertSee(__('مفيش صور لسه.'));
    }
}
