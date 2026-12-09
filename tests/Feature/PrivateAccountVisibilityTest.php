<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\PostRepositoryInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A private account's posts reach only the people it approved. */
class PrivateAccountVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function privateAuthorWithPost(string $body = 'بوست خاص جدا'): array
    {
        $owner = User::factory()->create(['is_private' => true]);
        $post = Post::create(['user_id' => $owner->id, 'body' => $body]);

        return [$owner, $post];
    }

    public function test_explore_leaves_a_private_account_out(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/explore')->assertOk()->assertDontSee($post->body);

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->get('/explore')->assertOk()->assertSee($post->body);
    }

    public function test_the_ranked_feed_leaves_a_private_account_out(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();

        $ids = app(PostRepositoryInterface::class)->rankedFor($stranger, 10)->pluck('id');
        $this->assertFalse($ids->contains($post->id));

        $stranger->following()->attach($owner->id);

        $ids = app(PostRepositoryInterface::class)->rankedFor($stranger, 10)->pluck('id');
        $this->assertTrue($ids->contains($post->id));
    }

    public function test_the_profile_hides_the_posts_from_a_stranger(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/@'.$owner->username)->assertOk()->assertDontSee($post->body);

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->get('/@'.$owner->username)->assertOk()->assertSee($post->body);
    }

    public function test_opening_the_same_profile_twice_in_a_day_is_fine(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/@'.$owner->username)->assertOk();
        $this->actingAs($stranger)->get('/@'.$owner->username)->assertOk();

        $this->assertSame(1, \App\Models\ProfileView::where('viewed_id', $owner->id)->count());
    }

    public function test_the_api_refuses_the_posts_of_a_private_account(): void
    {
        [$owner] = $this->privateAuthorWithPost();
        $stranger = User::factory()->create();
        [, $token] = ApiToken::issue($stranger);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/users/'.$owner->username.'/posts')
            ->assertForbidden();

        $stranger->following()->attach($owner->id);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/users/'.$owner->username.'/posts')
            ->assertOk();
    }

    public function test_the_owner_still_sees_their_own_posts(): void
    {
        [$owner, $post] = $this->privateAuthorWithPost();

        $this->actingAs($owner)->get('/@'.$owner->username)->assertOk()->assertSee($post->body);
    }
    public function test_a_private_accounts_people_list_is_not_public(): void
    {
        $owner = User::factory()->create(['is_private' => true]);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/@'.$owner->username.'/followers')->assertForbidden();
        $this->actingAs($stranger)->get('/@'.$owner->username.'/following')->assertForbidden();

        $stranger->following()->attach($owner->id);

        $this->actingAs($stranger)->get('/@'.$owner->username.'/followers')->assertOk();
        $this->actingAs($stranger)->get('/@'.$owner->username.'/following')->assertOk();
    }
}
