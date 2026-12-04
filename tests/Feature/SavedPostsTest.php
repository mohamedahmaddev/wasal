<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedPostsTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(User $author, string $body = 'بوست للاختبار'): Post
    {
        return Post::create(['user_id' => $author->id, 'body' => $body]);
    }

    public function test_saving_a_post_flips_both_ways(): void
    {
        $me = User::factory()->create();
        $post = $this->makePost(User::factory()->create());

        $this->actingAs($me)->postJson('/posts/'.$post->id.'/save')
            ->assertOk()->assertJson(['saved' => true]);

        $this->assertTrue($me->savedPosts()->where('post_id', $post->id)->exists());

        $this->actingAs($me)->postJson('/posts/'.$post->id.'/save')
            ->assertOk()->assertJson(['saved' => false]);

        $this->assertFalse($me->savedPosts()->where('post_id', $post->id)->exists());
    }

    public function test_saving_a_repost_saves_the_original(): void
    {
        $me = User::factory()->create();
        $original = $this->makePost(User::factory()->create(), 'الأصل');
        $repost = Post::create(['user_id' => User::factory()->create()->id, 'repost_of_id' => $original->id, 'body' => '']);

        $this->actingAs($me)->postJson('/posts/'.$repost->id.'/save')->assertOk();

        $this->assertTrue($me->savedPosts()->where('post_id', $original->id)->exists());
        $this->assertFalse($me->savedPosts()->where('post_id', $repost->id)->exists());
    }

    public function test_the_saved_page_lists_only_my_saves(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->makePost(User::factory()->create(), 'بوست حفظته');
        $theirs = $this->makePost(User::factory()->create(), 'بوست مش بتاعي');

        $me->savedPosts()->attach($mine->id);
        $other->savedPosts()->attach($theirs->id);

        $this->actingAs($me)->get('/saved')
            ->assertOk()
            ->assertSee('بوست حفظته')
            ->assertDontSee('بوست مش بتاعي');
    }

    public function test_the_saved_page_shows_an_empty_state(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/saved')
            ->assertOk()
            ->assertSee('مفيش حاجة محفوظة لسه.', false);
    }

    public function test_a_guest_cannot_save_or_open_the_page(): void
    {
        $post = $this->makePost(User::factory()->create());

        $this->post('/posts/'.$post->id.'/save')->assertRedirect('/login');
        $this->get('/saved')->assertRedirect('/login');
    }
}
