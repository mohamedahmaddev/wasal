<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PerRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Who blocked me" is read once per request and kept, because a list screen
 * asks it for every row. Blocking somebody has to drop that answer, or the rest
 * of the same request still believes nothing changed.
 */
class BlockCacheTest extends TestCase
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

    public function test_blocking_clears_the_other_persons_cached_answer(): void
    {
        $me = User::factory()->create();
        $them = User::factory()->create();

        // Primed the way a page would prime it before the block happens.
        $this->assertFalse($them->blockedMeIds()->contains($me->id));

        $this->actingAs($me)->post(route('users.block', $them))->assertRedirect();

        $this->assertTrue($them->blockedMeIds()->contains($me->id), 'the blocked side must see the new state');
    }

    public function test_unblocking_clears_it_too(): void
    {
        $me = User::factory()->create();
        $them = User::factory()->create();
        $me->blockedUsers()->attach($them->id);

        $this->assertTrue($them->blockedMeIds()->contains($me->id));

        $this->actingAs($me)->post(route('users.block', $them))->assertRedirect();

        $this->assertFalse($them->blockedMeIds()->contains($me->id));
    }
}
