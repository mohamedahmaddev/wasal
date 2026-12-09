<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A private account's story is for the followers it approved, nobody else. */
class PrivateAccountStoryTest extends TestCase
{
    use RefreshDatabase;

    private function privateOwnerWithStory(): array
    {
        $owner = User::factory()->create(['is_private' => true]);
        // The story itself says "everyone": the account is the narrower choice.
        $story = Story::create(['user_id' => $owner->id, 'body' => 'ستوري خاص', 'audience' => 'everyone']);

        return [$owner, $story];
    }

    public function test_a_stranger_cannot_open_the_story_and_a_follower_can(): void
    {
        [$owner, $story] = $this->privateOwnerWithStory();
        $stranger = User::factory()->create();

        $this->assertFalse($stranger->canViewStory($story->fresh()));
        $this->assertFalse($stranger->canViewStoriesOf($owner));
        $this->actingAs($stranger)->get('/stories/@'.$owner->username)->assertForbidden();

        $stranger->following()->attach($owner->id);

        $this->assertTrue($stranger->fresh()->canViewStory($story->fresh()));
        $this->assertTrue($stranger->fresh()->canViewStoriesOf($owner));
        $this->actingAs($stranger)->get('/stories/@'.$owner->username)->assertOk();
    }

    public function test_the_owner_still_sees_their_own_story(): void
    {
        [$owner, $story] = $this->privateOwnerWithStory();

        $this->assertTrue($owner->canViewStory($story->fresh()));
        $this->actingAs($owner)->get('/stories/@'.$owner->username)->assertOk();
    }

    public function test_the_app_api_says_the_same(): void
    {
        [$owner] = $this->privateOwnerWithStory();
        $stranger = User::factory()->create();
        [, $token] = ApiToken::issue($stranger);
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($auth)->getJson('/api/v1/users/'.$owner->username.'/stories')->assertNotFound();

        $stranger->following()->attach($owner->id);

        $this->withHeaders($auth)->getJson('/api/v1/users/'.$owner->username.'/stories')->assertOk();
    }
}
