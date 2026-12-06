<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hashtags in the app: the trending row and one tag's feed. */
class ApiHashtagsTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function write(User $author, string $body, string ...$tags): Post
    {
        $post = Post::create(['user_id' => $author->id, 'body' => $body]);

        foreach ($tags as $tag) {
            Hashtag::firstOrCreate(['name' => $tag])->posts()->attach($post->id);
        }

        return $post;
    }

    public function test_trending_lists_the_busiest_tags_first(): void
    {
        $me = User::factory()->create();
        $writer = User::factory()->create();

        $this->write($writer, 'عن الكتب', 'كتب');
        $this->write($writer, 'عن الكتب تاني', 'كتب');
        $this->write($writer, 'عن القهوة', 'قهوة');

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/hashtags')->assertOk();
        $rows = collect($res->json('hashtags'));

        $this->assertSame('كتب', $rows[0]['name']);
        $this->assertSame(2, $rows[0]['posts']);
        $this->assertSame('قهوة', $rows[1]['name']);
    }

    public function test_one_tag_returns_only_its_posts_newest_first(): void
    {
        $me = User::factory()->create();
        $writer = User::factory()->create();
        $old = $this->write($writer, 'قديم', 'كتب');
        $new = $this->write($writer, 'جديد', 'كتب');
        $other = $this->write($writer, 'مش من التاج', 'قهوة');

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/hashtags/كتب')->assertOk();
        $ids = collect($res->json('data'))->pluck('id')->all();

        $this->assertContains($new->id, $ids);
        $this->assertContains($old->id, $ids);
        $this->assertNotContains($other->id, $ids);
        $this->assertSame($new->id, $ids[0]);
    }

    public function test_a_blocked_author_disappears_from_the_tag_feed(): void
    {
        $me = User::factory()->create();
        $writer = User::factory()->create();
        $this->write($writer, 'بوست من حد محظور', 'كتب');
        $me->blockedUsers()->attach($writer->id);

        $res = $this->withHeaders($this->headers($me))->getJson('/api/v1/hashtags/كتب')->assertOk();

        $this->assertSame([], $res->json('data'));
    }

    public function test_an_unknown_tag_is_a_404(): void
    {
        $me = User::factory()->create();

        $this->withHeaders($this->headers($me))->getJson('/api/v1/hashtags/مش_موجود')->assertNotFound();
    }
}
