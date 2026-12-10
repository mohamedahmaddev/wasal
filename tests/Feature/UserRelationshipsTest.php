<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Blocking and muting read through the model's own relationships now, so these
 * check the ids they hand the feed queries.
 */
class UserRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocked_ids_cover_both_directions_once_each(): void
    {
        $me = User::factory()->create();
        $iBlocked = User::factory()->create();
        $blockedMe = User::factory()->create();

        $me->blockedUsers()->attach($iBlocked->id);
        $blockedMe->blockedUsers()->attach($me->id);

        $ids = $me->blockedUserIds()->all();

        $this->assertCount(2, $ids);
        $this->assertEqualsCanonicalizing([$iBlocked->id, $blockedMe->id], $ids);
    }

    public function test_muted_ids_are_the_people_i_muted(): void
    {
        $me = User::factory()->create();
        $muted = User::factory()->create();
        $other = User::factory()->create();

        $me->mutedUsers()->attach($muted->id);

        $this->assertSame([$muted->id], $me->mutedUserIds()->all());
        $this->assertNotContains($other->id, $me->mutedUserIds()->all());
    }

    public function test_hidden_post_ids_come_from_the_relationship(): void
    {
        $me = User::factory()->create();
        $kept = \App\Models\Post::create(['user_id' => $me->id, 'body' => 'بيفضل']);
        $hidden = \App\Models\Post::create(['user_id' => $me->id, 'body' => 'مخفي']);

        $me->hiddenPosts()->attach($hidden->id);

        $this->assertSame([$hidden->id], $me->hiddenPostIds()->all());
        $this->assertNotContains($kept->id, $me->hiddenPostIds()->all());
    }

    public function test_hidden_authors_merge_blocks_and_mutes(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $muted = User::factory()->create();

        $me->blockedUsers()->attach($blocked->id);
        $me->mutedUsers()->attach($muted->id);

        $this->assertEqualsCanonicalizing([$blocked->id, $muted->id], $me->hiddenAuthorIds()->all());
    }
}
