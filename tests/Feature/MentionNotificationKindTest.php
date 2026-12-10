<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A mention rings the bell like everything else, so it needs its own kind: the
 * chip narrows the list, and the row shows the face of whoever wrote the name.
 */
class MentionNotificationKindTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_mention_bell_carries_the_mention_kind(): void
    {
        $me = User::factory()->create(['username' => 'kind_me']);
        $author = User::factory()->create(['username' => 'kind_author', 'name' => 'سارة']);

        Post::create(['user_id' => $author->id, 'body' => 'يا @kind_me شوفي ده']);

        $bell = $me->fresh()->notifications()->first();

        $this->assertNotNull($bell);
        $this->assertSame('mention', $bell->data['kind'] ?? null);
        $this->assertSame($author->id, $bell->data['actor_id'] ?? null);
    }

    public function test_the_chip_shows_mentions_and_leaves_the_rest_out(): void
    {
        $me = User::factory()->create(['username' => 'chip_me']);
        $author = User::factory()->create(['username' => 'chip_author', 'name' => 'سارة']);

        $mine = Post::create(['user_id' => $me->id, 'body' => 'بوستي']);
        $this->actingAs($author)->post(route('posts.like', $mine));
        Post::create(['user_id' => $author->id, 'body' => 'يا @chip_me شوفي ده']);

        $mentions = $this->actingAs($me)->get(route('notifications', ['type' => 'mention']))->assertOk()->getContent();

        $this->assertStringContainsString('ذكرك في بوست', $mentions);
        $this->assertStringNotContainsString('عمل لايك', $mentions);
    }
}
