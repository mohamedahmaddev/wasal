<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A tag with capitals has to link to the stored (lower-case) tag page. */
class HashtagLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_mixed_case_tag_links_to_the_lower_case_page(): void
    {
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بنكتب #Flutter كل يوم']);

        $html = $post->linkedBody();

        $this->assertStringContainsString('/hashtags/flutter', $html);
        // What the reader sees keeps the capitals they typed.
        $this->assertStringContainsString('#Flutter', $html);
    }

    public function test_the_linked_tag_page_opens(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'كلام عن #Flutter']);
        $post->hashtags()->attach(\App\Models\Hashtag::firstOrCreate(['name' => 'flutter'])->id);

        $this->actingAs($me)->get('/hashtags/flutter')->assertOk();
    }
}
