<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Explore used to be a bare list of posts. The app has always had the trending
 * tags above it, so a new account had something to tap on the phone and nothing
 * on the website.
 */
class ExploreDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_most_used_tags_sit_above_the_posts(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();

        $quiet = Hashtag::create(['name' => 'هادئ']);
        $loud = Hashtag::create(['name' => 'ترند']);

        $first = Post::create(['user_id' => $author->id, 'body' => 'بوست #ترند']);
        $first->hashtags()->attach($loud->id);
        $second = Post::create(['user_id' => $author->id, 'body' => 'تاني #ترند']);
        $second->hashtags()->attach($loud->id);
        $third = Post::create(['user_id' => $author->id, 'body' => 'بوست #هادئ']);
        $third->hashtags()->attach($quiet->id);

        $this->actingAs($me)->get('/explore')
            ->assertOk()
            ->assertSee(__('الهاشتاجات الترند'))
            ->assertSeeInOrder(['#ترند · 2', '#هادئ · 1']);
    }

    public function test_a_tag_nobody_used_is_not_trending(): void
    {
        $me = User::factory()->create();
        Hashtag::create(['name' => 'فاضي']);

        $this->actingAs($me)->get('/explore')
            ->assertOk()
            ->assertDontSee(__('الهاشتاجات الترند'))
            // The strip is the only thing that carries this attribute.
            ->assertDontSee('data-trending-tag', false);
    }

    public function test_the_page_offers_the_three_doors(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/explore')
            ->assertOk()
            ->assertSee(route('groups.index'), false)
            ->assertSee(route('pages.index'), false)
            ->assertSee(route('search'), false);
    }
}
