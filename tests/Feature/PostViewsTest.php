<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A view is a reader, counted once a day, and the author is not a reader. */
class PostViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_post_counts_once_a_day_and_never_for_its_author(): void
    {
        $author = User::factory()->create();
        $reader = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست-المشاهدات']);

        // The author opening their own post does not count.
        $this->actingAs($author)->get('/posts/'.$post->id)->assertOk();
        $this->assertSame(0, $post->fresh()->views);

        // A reader counts once, and a reload the same day does not add again.
        $this->actingAs($reader)->get('/posts/'.$post->id)->assertOk();
        $this->assertSame(1, $post->fresh()->views);
        $this->actingAs($reader)->get('/posts/'.$post->id)->assertOk();
        $this->assertSame(1, $post->fresh()->views);

        // The app's own open path counts the same way, and another reader adds one.
        $other = User::factory()->create();
        [, $token] = ApiToken::issue($other);
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/posts/'.$post->id)->assertOk()
            ->assertJsonPath('data.views', 2);
        $this->assertSame(2, $post->fresh()->views);
    }
}
