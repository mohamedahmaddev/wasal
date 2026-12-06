<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pages in the phone app: the same list, page, follow and create the website has. */
class ApiPagesTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function makePage(User $owner, array $overrides = []): Page
    {
        return Page::create(array_merge([
            'name' => 'مطعم النيل',
            'slug' => Page::uniqueSlug(' Nile Restaurant '.$owner->id),
            'category' => 'business',
            'about' => 'أكل بيتي',
            'owner_id' => $owner->id,
        ], $overrides));
    }

    public function test_the_list_returns_pages_with_their_owner_and_counts(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create(['name' => 'Owner Person']);
        $page = $this->makePage($owner);
        $page->followers()->attach($owner->id);

        $this->getJson('/api/v1/pages', $this->headers($me))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'مطعم النيل')
            ->assertJsonPath('data.0.owner.username', $owner->username)
            ->assertJsonPath('data.0.followers_count', 1)
            ->assertJsonPath('data.0.following', false)
            ->assertJsonStructure(['data' => [['id', 'slug', 'category', 'about', 'cover', 'owner', 'followers_count', 'following', 'mine']], 'mine', 'owned', 'categories']);
    }

    public function test_the_search_and_category_filters_narrow_the_list(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $this->makePage($owner, ['name' => 'مطعم النيل']);
        $this->makePage($owner, ['name' => 'مكتبة القاهرة', 'category' => 'education']);

        $this->getJson('/api/v1/pages?q='.urlencode('مكتبة'), $this->headers($me))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'مكتبة القاهرة');

        $this->getJson('/api/v1/pages?category=education', $this->headers($me))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'مكتبة القاهرة');
    }

    public function test_a_page_shows_its_posts(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $page = $this->makePage($owner);
        Post::create(['user_id' => $owner->id, 'page_id' => $page->id, 'body' => 'عرض النهاردة']);

        $this->getJson('/api/v1/pages/'.$page->slug, $this->headers($me))
            ->assertOk()
            ->assertJsonPath('page.slug', $page->slug)
            ->assertJsonPath('posts.0.body', 'عرض النهاردة');
    }

    public function test_following_and_unfollowing_in_one_call(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $page = $this->makePage($owner);
        $h = $this->headers($me);

        $this->postJson('/api/v1/pages/'.$page->slug.'/follow', [], $h)
            ->assertOk()->assertJsonPath('following', true)->assertJsonPath('followers_count', 1);

        $this->getJson('/api/v1/pages', $h)->assertOk()->assertJsonPath('data.0.following', true);
        $this->assertCount(1, $this->getJson('/api/v1/pages', $h)->json('mine'));

        $this->postJson('/api/v1/pages/'.$page->slug.'/follow', [], $h)
            ->assertOk()->assertJsonPath('following', false)->assertJsonPath('followers_count', 0);
    }

    public function test_creating_a_page_follows_it_for_the_owner(): void
    {
        $me = User::factory()->create();

        $res = $this->postJson('/api/v1/pages', [
            'name' => 'ورشة النجارة',
            'category' => 'business',
            'about' => 'أثاث',
        ], $this->headers($me))->assertCreated();

        $slug = $res->json('page.slug');
        $this->assertNotNull($slug);
        $this->assertSame(1, $res->json('page.followers_count'));
        $this->assertTrue($res->json('page.mine'));

        $this->assertDatabaseHas('pages', ['slug' => $slug, 'owner_id' => $me->id]);
        $this->assertDatabaseHas('page_followers', ['page_id' => $res->json('page.id'), 'user_id' => $me->id]);
    }

    public function test_a_bad_category_is_rejected(): void
    {
        $me = User::factory()->create();

        $this->postJson('/api/v1/pages', ['name' => 'صفحة', 'category' => 'nonsense'], $this->headers($me))
            ->assertStatus(422);
    }

    public function test_a_missing_page_is_a_404(): void
    {
        $me = User::factory()->create();

        $this->getJson('/api/v1/pages/no-such-page', $this->headers($me))->assertNotFound();
    }

    public function test_the_owner_posts_on_the_page_and_followers_are_told(): void
    {
        $owner = User::factory()->create();
        $follower = User::factory()->create();
        $page = $this->makePage($owner);
        $page->followers()->attach([$owner->id, $follower->id]);

        $this->postJson('/api/v1/pages/'.$page->slug.'/posts', ['body' => 'خصم 20% النهاردة'], $this->headers($owner))
            ->assertCreated()
            ->assertJsonPath('post.body', 'خصم 20% النهاردة');

        $this->assertDatabaseHas('posts', ['page_id' => $page->id, 'body' => 'خصم 20% النهاردة']);
        $this->assertSame(1, $follower->unreadNotifications()->count());
        $this->assertSame(0, $owner->unreadNotifications()->count());
    }

    public function test_someone_who_does_not_own_the_page_cannot_post_on_it(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $page = $this->makePage($owner);

        $this->postJson('/api/v1/pages/'.$page->slug.'/posts', ['body' => 'مش بتاعي'], $this->headers($stranger))
            ->assertForbidden();
    }

    public function test_the_owner_can_edit_a_page_and_the_slug_stays(): void
    {
        $owner = User::factory()->create();
        $page = $this->makePage($owner);
        $slug = $page->slug;

        $this->putJson('/api/v1/pages/'.$slug, [
            'name' => 'مطعم النيل الجديد',
            'category' => 'brand',
            'about' => 'فرع جديد',
        ], $this->headers($owner))
            ->assertOk()
            ->assertJsonPath('page.name', 'مطعم النيل الجديد')
            ->assertJsonPath('page.slug', $slug)
            ->assertJsonPath('page.category', 'brand');

        $this->assertDatabaseHas('pages', ['id' => $page->id, 'name' => 'مطعم النيل الجديد', 'slug' => $slug]);
    }

    public function test_a_stranger_cannot_edit_or_delete_the_page(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $page = $this->makePage($owner);
        $h = $this->headers($stranger);

        $this->putJson('/api/v1/pages/'.$page->slug, ['name' => 'اسم تاني', 'category' => 'business'], $h)->assertForbidden();
        $this->deleteJson('/api/v1/pages/'.$page->slug, [], $h)->assertForbidden();
        $this->assertDatabaseHas('pages', ['id' => $page->id]);
    }

    public function test_deleting_a_page_takes_its_posts_and_followers(): void
    {
        $owner = User::factory()->create();
        $follower = User::factory()->create();
        $page = $this->makePage($owner);
        $page->followers()->attach([$owner->id, $follower->id]);
        Post::create(['user_id' => $owner->id, 'page_id' => $page->id, 'body' => 'بوست هيتمسح']);

        $this->deleteJson('/api/v1/pages/'.$page->slug, [], $this->headers($owner))
            ->assertOk()->assertJsonPath('deleted', true);

        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
        $this->assertDatabaseMissing('posts', ['page_id' => $page->id]);
        $this->assertDatabaseMissing('page_followers', ['page_id' => $page->id]);
    }

    public function test_the_owner_uploads_a_cover_and_outsiders_cannot(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $page = $this->makePage($owner);

        $this->withHeaders($this->headers($owner))
            ->post('/api/v1/pages/'.$page->slug.'/cover', ['image' => \Illuminate\Http\UploadedFile::fake()->image('cover.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('page.slug', $page->slug);

        $this->assertNotNull($page->fresh()->cover);

        $this->withHeaders($this->headers($stranger))
            ->post('/api/v1/pages/'.$page->slug.'/cover', ['image' => \Illuminate\Http\UploadedFile::fake()->image('cover.jpg', 1600, 900)], ['Accept' => 'application/json'])
            ->assertForbidden();
    }
}
