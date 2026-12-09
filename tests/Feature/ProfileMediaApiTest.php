<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileMediaApiTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_profile_posts_endpoint_can_return_only_the_pictures(): void
    {
        $me = User::factory()->create();
        $h = $this->headers($me);
        Post::create(['user_id' => $me->id, 'body' => 'نص بس']);
        Post::create(['user_id' => $me->id, 'body' => 'مع صورة', 'image' => 'posts/a.jpg']);

        $all = $this->withHeaders($h)->getJson('/api/v1/users/'.$me->username.'/posts')->assertOk()->json('data');
        $this->assertCount(2, $all);

        $media = $this->withHeaders($h)->getJson('/api/v1/users/'.$me->username.'/posts?media=1')->assertOk()->json('data');
        $this->assertCount(1, $media);
        $this->assertNotEmpty($media[0]['image'] ?? null);
    }

    public function test_the_media_filter_keeps_the_private_account_rule(): void
    {
        $owner = User::factory()->create(['is_private' => true]);
        Post::create(['user_id' => $owner->id, 'body' => 'صورتي', 'image' => 'posts/b.jpg']);
        $stranger = User::factory()->create();

        $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/users/'.$owner->username.'/posts?media=1')
            ->assertStatus(403);

        $this->withHeaders($this->headers($owner))
            ->getJson('/api/v1/users/'.$owner->username.'/posts?media=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
