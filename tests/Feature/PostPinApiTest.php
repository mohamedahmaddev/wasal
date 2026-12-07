<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostPinApiTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_pins_and_unpins_my_post_and_keeps_one_pin(): void
    {
        $me = User::factory()->create();
        $h = $this->headers($me);
        $first = Post::create(['user_id' => $me->id, 'body' => 'الأول']);
        $second = Post::create(['user_id' => $me->id, 'body' => 'التاني']);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$first->id.'/pin')->assertOk()->assertJsonPath('pinned', true);
        $this->assertNotNull($first->fresh()->pinned_at);

        // A second pin takes the first one down: one pinned post per profile.
        $this->withHeaders($h)->postJson('/api/v1/posts/'.$second->id.'/pin')->assertOk()->assertJsonPath('pinned', true);
        $this->assertNull($first->fresh()->pinned_at);
        $this->assertNotNull($second->fresh()->pinned_at);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$second->id.'/pin')->assertOk()->assertJsonPath('pinned', false);
        $this->assertNull($second->fresh()->pinned_at);
    }

    public function test_the_pinned_post_leads_the_profile_list(): void
    {
        $me = User::factory()->create();
        $h = $this->headers($me);
        $old = Post::create(['user_id' => $me->id, 'body' => 'قديم']);
        $new = Post::create(['user_id' => $me->id, 'body' => 'جديد']);

        $this->withHeaders($h)->getJson('/api/v1/users/'.$me->username.'/posts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id);

        $this->withHeaders($h)->postJson('/api/v1/posts/'.$old->id.'/pin')->assertOk();

        $this->withHeaders($h)->getJson('/api/v1/users/'.$me->username.'/posts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $old->id)
            ->assertJsonPath('data.0.pinned', true)
            ->assertJsonPath('data.1.pinned', false);
    }

    public function test_nobody_pins_someone_elses_post(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $theirs = Post::create(['user_id' => $other->id, 'body' => 'بتاع غيري']);

        $this->withHeaders($this->headers($me))->postJson('/api/v1/posts/'.$theirs->id.'/pin')->assertForbidden();
        $this->assertNull($theirs->fresh()->pinned_at);
    }
}
