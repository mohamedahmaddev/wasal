<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_post_page_sends_the_post_into_a_chat(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara']);
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'هاي']);
        $post = Post::create(['user_id' => $friend->id, 'body' => 'بوست عاجبني']);

        // The page offers my conversations to pick from.
        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('ابعت البوست في محادثة')
            ->assertSee('سارة أحمد');

        $this->actingAs($me)
            ->post(route('posts.share', $post), ['username' => 'sara'])
            ->assertRedirect(route('chat.show', $friend));

        $sent = Message::where('sender_id', $me->id)->where('receiver_id', $friend->id)->latest('id')->first();
        $this->assertNotNull($sent);
        $this->assertStringContainsString(route('posts.show', $post), (string) $sent->body);
    }

    public function test_nobody_sends_a_post_to_themselves(): void
    {
        $me = User::factory()->create(['username' => 'me_myself']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوستي']);

        $this->actingAs($me)
            ->post(route('posts.share', $post), ['username' => 'me_myself'])
            ->assertNotFound();

        $this->assertSame(0, Message::count());
    }
}
