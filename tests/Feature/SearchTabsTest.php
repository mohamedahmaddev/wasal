<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The search page has tabs: one kind of result at a time instead of five lists. */
class SearchTabsTest extends TestCase
{
    use RefreshDatabase;

    private function seedResults(): User
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'POSTMARK body here']);
        Hashtag::firstOrCreate(['name' => 'tagmark'])->posts()->attach($post->id);
        User::factory()->create(['name' => 'MARK Person', 'username' => 'mark_person']);

        return User::factory()->create();
    }

    public function test_the_people_tab_shows_people_only(): void
    {
        $me = $this->seedResults();

        $this->actingAs($me)->get('/search?q=MARK&type=people')
            ->assertOk()
            ->assertSee('data-section="people"', false)
            ->assertSee('MARK Person')
            ->assertDontSee('data-section="posts"', false)
            ->assertDontSee('data-section="hashtags"', false);
    }

    public function test_the_posts_tab_shows_posts_only(): void
    {
        $me = $this->seedResults();

        $this->actingAs($me)->get('/search?q=MARK&type=posts')
            ->assertOk()
            ->assertSee('data-section="posts"', false)
            ->assertSee('POSTMARK body here')
            ->assertDontSee('data-section="people"', false)
            ->assertDontSee('data-section="hashtags"', false);
    }

    public function test_the_hashtags_tab_shows_tags_only(): void
    {
        $me = $this->seedResults();

        $this->actingAs($me)->get('/search?q=MARK&type=hashtags')
            ->assertOk()
            ->assertSee('data-section="hashtags"', false)
            ->assertDontSee('data-section="posts"', false)
            ->assertDontSee('data-section="people"', false);
    }

    public function test_no_tab_still_shows_everything_and_a_bad_tab_falls_back(): void
    {
        $me = $this->seedResults();

        $this->actingAs($me)->get('/search?q=MARK')
            ->assertOk()
            ->assertSee('data-section="people"', false)
            ->assertSee('data-section="posts"', false)
            ->assertSee('data-section="hashtags"', false);

        $this->actingAs($me)->get('/search?q=MARK&type=nonsense')
            ->assertOk()
            ->assertSee('data-section="posts"', false)
            ->assertSee('data-section="people"', false);
    }
}
