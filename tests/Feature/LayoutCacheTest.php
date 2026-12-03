<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LayoutCacheTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The array store keeps objects in memory, so a broken cache payload only
     * shows up on a store that serialises. Production uses the file store, so the
     * layout is rendered twice through it here.
     */
    public function test_the_layout_renders_with_a_serialising_cache_store(): void
    {
        config(['cache.default' => 'file']);
        Cache::store('file')->clear();

        $user = User::factory()->create();
        Post::create(['user_id' => $user->id, 'body' => 'بوست #وصال']);

        $this->actingAs($user)->get('/')->assertOk();
        $this->actingAs($user)->get('/')->assertOk();

        Cache::store('file')->clear();
    }
}
