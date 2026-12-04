<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_author_can_fix_a_typo(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست فيه غلطة']);

        $this->actingAs($me)->put(route('posts.update', $post), ['body' => 'بوست من غير غلطة'])
            ->assertRedirect(route('posts.show', $post));

        $post->refresh();
        $this->assertSame('بوست من غير غلطة', $post->body);
        $this->assertNotNull($post->edited_at);
    }

    public function test_the_edited_post_says_it_was_edited(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'قبل']);

        $this->actingAs($me)->put(route('posts.update', $post), ['body' => 'بعد']);

        $this->actingAs($me)->get(route('posts.show', $post))->assertOk()->assertSee('معدّل');
    }

    public function test_someone_else_cannot_edit_or_open_the_editor(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بتاعي']);

        $this->actingAs($other)->get(route('posts.edit', $post))->assertForbidden();
        $this->actingAs($other)->put(route('posts.update', $post), ['body' => 'محاولة'])->assertForbidden();

        $this->assertSame('بتاعي', $post->fresh()->body);
    }

    public function test_an_empty_body_is_refused_and_nothing_changes(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'نص']);

        $this->actingAs($me)->put(route('posts.update', $post), ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertSame('نص', $post->fresh()->body);
        $this->assertNull($post->fresh()->edited_at);
    }

    public function test_hashtags_follow_the_new_words(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'كلام #قديم']);
        $post->hashtags()->sync([Hashtag::firstOrCreate(['name' => 'قديم'])->id]);

        $this->actingAs($me)->put(route('posts.update', $post), ['body' => 'كلام #جديد']);

        $this->assertSame(['جديد'], $post->fresh()->hashtags()->pluck('name')->all());
    }

    public function test_a_repost_has_no_editor(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $original = Post::create(['user_id' => $author->id, 'body' => 'الأصل']);
        $repost = Post::create(['user_id' => $me->id, 'repost_of_id' => $original->id, 'body' => '']);

        $this->actingAs($me)->get(route('posts.show', $repost))->assertOk()
            ->assertDontSee(route('posts.edit', $repost));
    }

    public function test_opening_a_notification_marks_it_read(): void
    {
        $me = User::factory()->create();
        $me->notify(new SocialActivity(message: 'خبر', url: '/posts/1'));

        $notification = $me->fresh()->notifications()->first();

        $this->actingAs($me)->get(route('notifications.open', $notification->id))
            ->assertRedirect('/posts/1');

        $this->assertNotNull($me->fresh()->notifications()->first()->read_at);
    }

    public function test_you_cannot_open_someone_elses_notification(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $other->notify(new SocialActivity(message: 'خبر', url: '/posts/1'));

        $notification = $other->fresh()->notifications()->first();

        $this->actingAs($me)->get(route('notifications.open', $notification->id))->assertNotFound();
        $this->assertNull($other->fresh()->notifications()->first()->read_at);
    }
}
