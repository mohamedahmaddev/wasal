<?php

namespace Tests\Feature;

use App\Events\PostLiked;
use App\Listeners\SendSocialNotification;
use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Muting an account keeps their posts out of everything I scroll, without
 * blocking them: their profile still opens and they are never told.
 */
class MutedUserTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(User $author, string $body): Post
    {
        return Post::create(['user_id' => $author->id, 'body' => $body]);
    }

    public function test_a_muted_author_leaves_the_feed_but_keeps_the_profile(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create(['username' => 'loud_one']);
        $this->makePost($author, 'بوست من حد زهقت منه');
        $mine = $this->makePost($me, 'بوست بتاعي');

        $this->actingAs($me)->get('/explore')
            ->assertOk()
            ->assertSee('بوست من حد زهقت منه');

        $me->mutedUsers()->attach($author->id);

        $this->actingAs($me)->get('/explore')
            ->assertOk()
            ->assertDontSee('بوست من حد زهقت منه')
            ->assertSee($mine->body);

        // The profile is still his to read: muting is not blocking.
        $this->actingAs($me)->get('/@loud_one')->assertOk()->assertSee('بوست من حد زهقت منه');
    }

    public function test_the_latest_feed_drops_the_muted_author(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $me->following()->attach($author->id);
        $this->makePost($author, 'بوست من حد مكتوم');

        $me->mutedUsers()->attach($author->id);

        $this->actingAs($me)->get('/?sort=latest')->assertOk()->assertDontSee('بوست من حد مكتوم');
    }

    public function test_search_and_hashtag_pages_leave_the_muted_author_out(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $hidden = $this->makePost($author, 'كلام في الهاشتاج النهاردة');
        Hashtag::firstOrCreate(['name' => 'خبر'])->posts()->attach($hidden->id);

        $me->mutedUsers()->attach($author->id);

        $this->actingAs($me)->get('/search?q='.urlencode('الهاشتاج'))
            ->assertOk()
            ->assertDontSee($hidden->body);

        $this->actingAs($me)->get('/hashtags/خبر')->assertOk()->assertDontSee($hidden->body);
    }

    public function test_a_muted_author_leaves_the_story_bar(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create(['username' => 'loud_one']);
        $me->following()->attach($author->id);
        $author->stories()->create(['body' => 'ستوري من حد مكتوم', 'audience' => 'everyone']);

        [, $token] = ApiToken::issue($me);
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($headers)->getJson('/api/v1/stories')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $me->mutedUsers()->attach($author->id);

        $this->withHeaders($headers)->getJson('/api/v1/stories')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_muted_author_cannot_ring_the_bell(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();

        (new SendSocialNotification)->handle(new PostLiked($this->makePost($me, 'بوست بتاعي'), $author));
        $this->assertSame(1, $me->fresh()->notifications()->count());

        $me->mutedUsers()->attach($author->id);

        (new SendSocialNotification)->handle(new PostLiked($this->makePost($me, 'بوست تاني'), $author));
        $this->assertSame(1, $me->fresh()->notifications()->count());
    }

    public function test_the_app_can_mute_list_and_unmute(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create(['username' => 'loud_one']);
        [, $token] = ApiToken::issue($me);
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($headers)->postJson('/api/v1/settings/mute/loud_one')
            ->assertOk()->assertJson(['muted' => true]);

        $this->withHeaders($headers)->getJson('/api/v1/me/muted')
            ->assertOk()->assertJsonPath('data.0.username', 'loud_one');

        $this->withHeaders($headers)->postJson('/api/v1/settings/mute/loud_one')
            ->assertOk()->assertJson(['muted' => false]);

        $this->withHeaders($headers)->getJson('/api/v1/me/muted')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_you_cannot_mute_yourself(): void
    {
        $me = User::factory()->create(['username' => 'me_myself']);
        [, $token] = ApiToken::issue($me);

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/v1/settings/mute/me_myself')
            ->assertStatus(422);
    }
}
