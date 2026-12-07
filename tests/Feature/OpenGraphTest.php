<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A link pasted into WhatsApp used to show nothing but the URL. Now a profile
 * and a post carry a title, a description and a picture.
 */
class OpenGraphTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_link_previews_the_person(): void
    {
        $user = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara', 'bio' => 'بحب القراية']);
        $me = User::factory()->create();

        $res = $this->actingAs($me)->get('/@'.$user->username)->assertOk();

        $res->assertSee('<meta property="og:title" content="سارة أحمد (@sara)">', false);
        $res->assertSee('بحب القراية', false);
        $res->assertSee('property="og:image"', false);
        $res->assertSee('property="og:type" content="profile"', false);
    }

    public function test_a_post_link_previews_the_post(): void
    {
        $user = User::factory()->create(['name' => 'أحمد علي']);
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $user->id, 'body' => 'أول بوست ليا على وصال']);

        $res = $this->actingAs($me)->get('/posts/'.$post->id)->assertOk();

        $res->assertSee('أول بوست ليا على وصال', false);
        $res->assertSee('property="og:type" content="article"', false);
        $res->assertSee(route('posts.show', $post), false);
    }
}
