<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** People type a name in whichever shape they like; search finds it anyway. */
class ArabicSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_hamza_you_did_not_type_still_finds_the_post(): void
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'أحمد جاي بكرة الصبح']);

        $this->actingAs(User::factory()->create())
            ->get('/search?q='.urlencode('احمد'))
            ->assertOk()
            ->assertSee($post->body);
    }

    public function test_a_name_ending_in_alef_maqsura_finds_its_owner(): void
    {
        User::factory()->create(['name' => 'مصطفى كامل']);

        $this->actingAs(User::factory()->create())
            ->get('/search?q='.urlencode('مصطفي'))
            ->assertOk()
            ->assertSee('مصطفى كامل');
    }

    public function test_ta_marbuta_matches_ha(): void
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'مدرسة الأمل فتحت']);

        $this->actingAs(User::factory()->create())
            ->get('/search?q='.urlencode('مدرسه'))
            ->assertOk()
            ->assertSee($post->body);
    }

    public function test_the_dropdown_and_the_app_api_use_the_same_rule(): void
    {
        $author = User::factory()->create();
        Post::create(['user_id' => $author->id, 'body' => 'إسلام كتب الكلام ده']);

        $me = User::factory()->create();

        $this->actingAs($me)->getJson('/search/suggest?q='.urlencode('اسلام'))->assertOk()->assertJsonCount(1, 'posts');

        [, $token] = ApiToken::issue($me);
        $res = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/search?q='.urlencode('اسلام'))
            ->assertOk();
        $this->assertSame('إسلام كتب الكلام ده', $res->json('posts.0.body'));
    }
}
