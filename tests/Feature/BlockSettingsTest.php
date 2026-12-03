<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlockSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_settings_page_lists_blocked_accounts(): void
    {
        $me = User::factory()->create();
        $bad = User::factory()->create(['name' => 'حد مقرف', 'username' => 'bad_one']);
        $me->blockedUsers()->attach($bad->id);

        $this->actingAs($me)->get('/settings')
            ->assertOk()
            ->assertSee('حد مقرف')
            ->assertSee('إلغاء الحظر');
    }

    public function test_the_settings_page_shows_the_empty_state(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/settings')
            ->assertOk()
            ->assertSee('مفيش حد محظور دلوقتي.', false);
    }

    public function test_blocking_answers_json_and_cuts_the_follow(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->following()->attach($other->id);
        $other->following()->attach($me->id);

        $this->actingAs($me)->postJson("/users/{$other->id}/block")
            ->assertOk()
            ->assertJsonPath('blocked', true);

        $this->assertTrue($me->fresh()->hasBlocked($other));
        $this->assertFalse($me->fresh()->isFollowing($other));
        $this->assertFalse($other->fresh()->isFollowing($me));
    }

    public function test_unblocking_answers_json_and_removes_the_row(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->blockedUsers()->attach($other->id);

        $this->actingAs($me)->postJson("/users/{$other->id}/block")
            ->assertOk()
            ->assertJsonPath('blocked', false);

        $this->assertFalse($me->fresh()->hasBlocked($other));
    }

    public function test_blocking_yourself_is_refused(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson("/users/{$me->id}/block")->assertStatus(422);
    }

    public function test_a_blocked_persons_post_leaves_the_feed(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->following()->attach($other->id);
        Post::create(['user_id' => $other->id, 'body' => 'بوست هيختفي']);

        $this->actingAs($me)->postJson("/users/{$other->id}/block")->assertOk();

        $feed = $this->actingAs($me)->get('/')->assertOk()->viewData('posts');
        $this->assertCount(0, $feed);
    }
}
