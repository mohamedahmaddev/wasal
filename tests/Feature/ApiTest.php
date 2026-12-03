<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_posts_endpoint_returns_resources(): void
    {
        $user = User::factory()->create();
        Post::create(['user_id' => $user->id, 'body' => 'من الـ API']);

        $this->actingAs($user)
            ->getJson('/api/posts')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'body', 'author' => ['id', 'username'], 'counts']]]);
    }

    public function test_a_single_post_exposes_hashtags_and_comments(): void
    {
        $user = User::factory()->create();
        $post = Post::create(['user_id' => $user->id, 'body' => 'بوست #وصال']);

        $this->actingAs($user)
            ->getJson("/api/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('data.body', 'بوست #وصال')
            ->assertJsonStructure(['data' => ['hashtags', 'comments', 'liked_by_me']]);
    }

    public function test_the_user_endpoint_returns_counts(): void
    {
        $user = User::factory()->create();
        Post::create(['user_id' => $user->id, 'body' => 'x']);

        $this->actingAs($user)
            ->getJson("/api/users/{$user->username}")
            ->assertOk()
            ->assertJsonPath('data.username', $user->username)
            ->assertJsonStructure(['data' => ['counts' => ['posts', 'followers']]]);
    }

    public function test_guests_cannot_use_the_api(): void
    {
        $this->getJson('/api/posts')->assertUnauthorized();
    }
}
