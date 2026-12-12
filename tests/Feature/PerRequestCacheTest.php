<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PerRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The same question asked for every card on a page is answered once. This is
 * the cache a web request uses; commands and workers skip it, so here it is
 * switched on by hand.
 */
class PerRequestCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PerRequest::$allowInConsole = true;
    }

    protected function tearDown(): void
    {
        PerRequest::$allowInConsole = false;
        parent::tearDown();
    }

    public function test_the_block_list_is_read_once_and_forgotten_when_it_changes(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $queries = 0;
        DB::listen(function () use (&$queries) { $queries++; });

        $me->hasBlocked($other);
        $me->hasBlocked($other);
        $this->assertSame(2, $queries, 'the block list was read more than once');

        $me->blockedUsers()->attach($other->id);
        $me->forgetBlockedUsers();

        $this->assertTrue($me->hasBlocked($other));
    }

    public function test_the_saved_list_is_read_once(): void
    {
        $me = User::factory()->create();
        $post = \App\Models\Post::create(['user_id' => $me->id, 'body' => 'بوست']);
        $me->savedPosts()->attach($post->id);

        $queries = 0;
        DB::listen(function () use (&$queries) { $queries++; });

        $this->assertTrue($me->hasSavedPost($post->id));
        $this->assertTrue($me->hasSavedPost($post->id));
        $this->assertFalse($me->hasSavedPost($post->id + 100));

        $this->assertSame(1, $queries, 'the saved list was read more than once');
    }
}
