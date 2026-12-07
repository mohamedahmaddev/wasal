<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_feed_offers_people_to_follow(): void
    {
        $newbie = User::factory()->create(['username' => 'fresh_one']);
        User::factory()->create(['username' => 'other_one', 'name' => 'سارة']);

        $html = $this->actingAs($newbie)->get(route('feed'))->assertOk()->getContent();

        $this->assertStringContainsString('ابدأ بمتابعة ناس', $html);
        $this->assertStringContainsString('@other_one', $html);
    }

    public function test_a_feed_with_posts_does_not_show_the_suggestions_block(): void
    {
        $me = User::factory()->create(['username' => 'feed_me']);
        $author = User::factory()->create(['username' => 'feed_author']);
        Post::create(['user_id' => $author->id, 'body' => 'بوست في الفيد']);

        $html = $this->actingAs($me)->get(route('feed'))->assertOk()->getContent();

        $this->assertStringContainsString('بوست في الفيد', $html);
        $this->assertStringNotContainsString('ابدأ بمتابعة ناس', $html);
    }

    public function test_the_app_can_fetch_the_same_suggestions(): void
    {
        $me = User::factory()->create(['username' => 'api_me']);
        User::factory()->create(['username' => 'api_other', 'name' => 'منى']);
        [, $plain] = ApiToken::issue($me);

        $rows = $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/users/suggested')
            ->assertOk()
            ->json('data');

        $usernames = array_column($rows, 'username');
        $this->assertContains('api_other', $usernames);
        $this->assertNotContains('api_me', $usernames);
    }
}
