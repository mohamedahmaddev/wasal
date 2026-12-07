<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\PostRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostRevisionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_a_post_keeps_what_it_said_before(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'النسخة الأولى']);

        $this->actingAs($me)->put(route('posts.update', $post), ['body' => 'النسخة التانية'])->assertRedirect();
        $this->actingAs($me)->put(route('posts.update', $post), ['body' => 'النسخة التالتة'])->assertRedirect();

        $this->assertSame(2, PostRevision::count());
        $this->assertSame(['النسخة التانية', 'النسخة الأولى'], PostRevision::orderByDesc('id')->pluck('body')->all());

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('سجل التعديلات')
            ->assertSee('النسخة الأولى');
    }

    public function test_the_app_reads_the_edit_history(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'قديم']);
        [, $plain] = ApiToken::issue($me);

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->putJson('/api/v1/posts/'.$post->id, ['body' => 'جديد'])
            ->assertOk();

        $rows = $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/posts/'.$post->id.'/revisions')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame('قديم', $rows[0]['body']);
    }
}
