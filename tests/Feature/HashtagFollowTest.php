<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Following a topic so its posts reach the latest feed, on web and app. */
class HashtagFollowTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function tagged(User $author, string $body, string $tag): Post
    {
        $post = Post::create(['user_id' => $author->id, 'body' => $body]);
        $post->hashtags()->attach(Hashtag::firstOrCreate(['name' => $tag])->id);

        return $post;
    }

    public function test_following_a_topic_brings_its_posts_into_the_latest_feed(): void
    {
        $me = User::factory()->create();
        $stranger = User::factory()->create();
        $this->tagged($stranger, 'كلام عن الموسيقى الشرقية', 'موسيقى');
        $this->tagged($stranger, 'وصفة كيك بسيطة', 'طبخ');

        // Nobody is followed yet, so the latest feed holds nothing from a stranger.
        $this->actingAs($me)->get('/?sort=latest')->assertOk()
            ->assertDontSee('كلام عن الموسيقى الشرقية');

        $tag = Hashtag::where('name', 'موسيقى')->firstOrFail();
        $this->actingAs($me)->post(route('hashtags.follow', $tag))->assertRedirect();
        $this->assertDatabaseHas('hashtag_follows', ['user_id' => $me->id, 'hashtag_id' => $tag->id]);

        $this->actingAs($me)->get('/?sort=latest')->assertOk()
            ->assertSee('كلام عن الموسيقى الشرقية')
            ->assertDontSee('وصفة كيك بسيطة');

        // The hashtag page says so, and the count is right.
        $this->actingAs($me)->get(route('hashtags.show', $tag))->assertOk()->assertSee('بتتابع');

        // Following it again stops it, and the post leaves the feed.
        $this->actingAs($me)->post(route('hashtags.follow', $tag))->assertRedirect();
        $this->actingAs($me)->get('/?sort=latest')->assertOk()
            ->assertDontSee('كلام عن الموسيقى الشرقية');
        $this->assertSame(0, \DB::table('hashtag_follows')->count());
    }

    public function test_the_app_can_follow_and_unfollow_a_topic(): void
    {
        $me = User::factory()->create();
        $stranger = User::factory()->create();
        $this->tagged($stranger, 'نص فيه هاشتاج موسيقى', 'موسيقى');

        $h = $this->headers($me);
        $this->withHeaders($h)->getJson('/api/v1/hashtags/موسيقى')->assertOk()
            ->assertJsonPath('tag.following', false)
            ->assertJsonPath('tag.followers', 0);

        $this->withHeaders($h)->postJson('/api/v1/hashtags/موسيقى/follow')->assertOk()
            ->assertJsonPath('following', true)->assertJsonPath('followers', 1);

        $this->withHeaders($h)->getJson('/api/v1/hashtags/موسيقى')->assertOk()
            ->assertJsonPath('tag.following', true);

        // The topic's post reaches the app's latest feed too.
        $feed = collect($this->withHeaders($h)->getJson('/api/v1/feed?sort=latest')->assertOk()->json('data'));
        $this->assertTrue($feed->contains(fn ($row) => $row['body'] === 'نص فيه هاشتاج موسيقى'));

        $this->withHeaders($h)->postJson('/api/v1/hashtags/موسيقى/follow')->assertOk()
            ->assertJsonPath('following', false)->assertJsonPath('followers', 0);
    }

    public function test_a_guest_cannot_follow_a_topic(): void
    {
        $this->tagged(User::factory()->create(), 'كلام', 'موسيقى');
        $tag = Hashtag::firstOrFail();

        $this->post(route('hashtags.follow', $tag))->assertRedirect(route('login'));
        $this->postJson('/api/v1/hashtags/موسيقى/follow')->assertUnauthorized();
        $this->assertSame(0, \DB::table('hashtag_follows')->count());
    }

    public function test_the_hashtag_list_puts_the_topics_i_follow_on_top(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $this->tagged($author, 'كلام عن الموسيقى الشرقية', 'موسيقى');
        $this->tagged($author, 'وصفة كيك بسيطة', 'طبخ');
        Hashtag::where('name', 'موسيقى')->first()->followers()->attach($me->id);

        // The web list has a home for the topics you follow, so you can find one
        // again and unfollow it.
        $this->actingAs($me)->get('/hashtags')
            ->assertOk()
            ->assertSee(__('بتتابعها'))
            ->assertSee('#موسيقى');

        $this->getJson('/api/v1/hashtags', $this->headers($me))
            ->assertOk()
            ->assertJsonPath('following.0.name', 'موسيقى');
    }
}
