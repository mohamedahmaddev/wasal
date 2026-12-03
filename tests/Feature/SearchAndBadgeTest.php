<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchAndBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggestions_return_people_hashtags_and_posts(): void
    {
        $me = User::factory()->create();
        $sara = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara_ahmed']);
        Post::create(['user_id' => $sara->id, 'body' => 'كلام عن سارة في بوست']);
        Hashtag::create(['name' => 'سارة']);

        $res = $this->actingAs($me)->getJson('/search/suggest?q='.urlencode('سارة'))->assertOk();

        $this->assertSame('sara_ahmed', $res->json('users.0.username'));
        $this->assertSame('سارة', $res->json('hashtags.0.name'));
        $this->assertNotEmpty($res->json('posts'));
    }

    public function test_suggestions_are_empty_for_a_blank_query(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->getJson('/search/suggest?q=')
            ->assertOk()
            ->assertJsonPath('users', [])
            ->assertJsonPath('hashtags', [])
            ->assertJsonPath('posts', []);
    }

    public function test_suggestions_hide_blocked_people_and_their_posts(): void
    {
        $me = User::factory()->create();
        $bad = User::factory()->create(['name' => 'حد مقرف', 'username' => 'bad_one']);
        Post::create(['user_id' => $bad->id, 'body' => 'بوست من حد مقرف']);
        $me->blockedUsers()->attach($bad->id);

        $res = $this->actingAs($me)->getJson('/search/suggest?q='.urlencode('مقرف'))->assertOk();

        $this->assertSame([], $res->json('users'));
        $this->assertSame([], $res->json('posts'));
    }

    public function test_the_unread_endpoint_counts_unread_messages(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Message::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'body' => 'واحد']);
        Message::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'body' => 'اتنين']);
        Message::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'body' => 'قديم', 'read_at' => now()]);

        $this->actingAs($me)->getJson('/chat/unread')->assertOk()->assertJsonPath('count', 2);
    }
}
