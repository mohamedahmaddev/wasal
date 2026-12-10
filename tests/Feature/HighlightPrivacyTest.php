<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A shelf of stories is only as open as the stories on it. */
class HighlightPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    private function shelf(User $owner, string $title = 'رحلات'): void
    {
        $story = Story::create(['user_id' => $owner->id, 'image' => 'stories/trip.jpg']);
        $highlight = $owner->highlights()->create(['title' => $title]);
        $highlight->stories()->sync([$story->id]);
    }

    public function test_a_stranger_cannot_see_a_private_accounts_shelves(): void
    {
        $owner = User::factory()->create(['username' => 'shelf_private', 'is_private' => true]);
        $stranger = User::factory()->create(['username' => 'shelf_stranger']);
        $this->shelf($owner);

        $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/users/'.$owner->username.'/highlights')
            ->assertStatus(403);
    }

    public function test_a_blocked_person_gets_nothing_at_all(): void
    {
        $owner = User::factory()->create(['username' => 'shelf_owner']);
        $blocked = User::factory()->create(['username' => 'shelf_blocked']);
        $this->shelf($owner);
        $owner->blockedUsers()->attach($blocked->id);

        $this->withHeaders($this->headers($blocked))
            ->getJson('/api/v1/users/'.$owner->username.'/highlights')
            ->assertStatus(404);
    }

    public function test_a_follower_sees_the_shelves_and_a_stranger_sees_a_public_accounts(): void
    {
        $owner = User::factory()->create(['username' => 'shelf_private2', 'is_private' => true]);
        $fan = User::factory()->create(['username' => 'shelf_fan']);
        $fan->following()->attach($owner->id);
        $this->shelf($owner);

        $this->withHeaders($this->headers($fan))
            ->getJson('/api/v1/users/'.$owner->username.'/highlights')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $open = User::factory()->create(['username' => 'shelf_open']);
        $stranger = User::factory()->create(['username' => 'shelf_stranger2']);
        $this->shelf($open, 'مصاريف');

        $this->withHeaders($this->headers($stranger))
            ->getJson('/api/v1/users/'.$open->username.'/highlights')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
