<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SocialPlatformTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_feed_shows_posts(): void
    {
        $user = $this->user();
        Post::create(['user_id' => $user->id, 'body' => 'أهلاً بالعالم']);

        $this->actingAs($user)->get('/')->assertOk()->assertSee('أهلاً بالعالم');
    }

    public function test_posting_creates_hashtags(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/posts', ['body' => 'تجربة #وصال'])->assertRedirect();

        $post = Post::firstWhere('user_id', $user->id);
        $this->assertNotNull($post);
        $this->assertTrue($post->hashtags()->where('name', 'وصال')->exists());
    }

    public function test_post_body_is_required(): void
    {
        $this->actingAs($this->user())->post('/posts', ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_like_toggles_and_notifies_the_author(): void
    {
        Notification::fake();

        $author = $this->user();
        $reader = $this->user();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        $this->actingAs($reader)->post("/posts/{$post->id}/like");
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $reader->id]);
        Notification::assertSentTo($author, SocialActivity::class);

        $this->actingAs($reader)->post("/posts/{$post->id}/like");
        $this->assertDatabaseMissing('likes', ['post_id' => $post->id, 'user_id' => $reader->id]);
    }

    public function test_a_user_cannot_delete_someone_elses_post(): void
    {
        $author = $this->user();
        $other = $this->user();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        $this->actingAs($other)->delete("/posts/{$post->id}")->assertForbidden();
        $this->assertDatabaseHas('posts', ['id' => $post->id]);

        $this->actingAs($author)->delete("/posts/{$post->id}")->assertRedirect();
        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
    }

    public function test_commenting_notifies_the_author_and_post_owner_can_delete_it(): void
    {
        Notification::fake();

        $author = $this->user();
        $reader = $this->user();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        $this->actingAs($reader)->post("/posts/{$post->id}/comments", ['body' => 'تعليق']);
        $comment = $post->comments()->first();
        $this->assertNotNull($comment);
        Notification::assertSentTo($author, SocialActivity::class);

        $this->actingAs($author)->delete("/comments/{$comment->id}")->assertRedirect();
        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    }

    public function test_follow_toggles_and_notifies(): void
    {
        Notification::fake();

        $me = $this->user();
        $target = $this->user();

        $this->actingAs($me)->post("/users/{$target->id}/follow");
        $this->assertTrue($me->fresh()->isFollowing($target));
        Notification::assertSentTo($target, SocialActivity::class);

        $this->actingAs($me)->post("/users/{$target->id}/follow");
        $this->assertFalse($me->fresh()->isFollowing($target));
    }

    public function test_chat_message_is_stored_and_privacy_is_respected(): void
    {
        $me = $this->user();
        $friend = $this->user();

        $this->actingAs($me)->post("/chat/@{$friend->username}", ['body' => 'إزيك'])->assertRedirect();
        $this->assertDatabaseHas('messages', ['sender_id' => $me->id, 'receiver_id' => $friend->id, 'body' => 'إزيك']);

        $closed = $this->user(['message_privacy' => 'off']);
        $this->actingAs($me)->post("/chat/@{$closed->username}", ['body' => 'سلام'])->assertForbidden();
    }

    public function test_admin_area_is_closed_to_normal_users(): void
    {
        $this->actingAs($this->user())->get('/admin')->assertForbidden();
        $this->actingAs($this->user(['is_admin' => true]))->get('/admin')->assertOk();
    }

    public function test_profile_update_validates_username_and_saves_bio(): void
    {
        $me = $this->user();
        $taken = $this->user();

        $payload = [
            'name' => $me->name,
            'username' => $taken->username,
            'bio' => 'مبرمج',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
        ];

        $this->actingAs($me)->put('/profile', $payload)->assertSessionHasErrors('username');

        $payload['username'] = 'new_name_1';
        $this->actingAs($me)->put('/profile', $payload)->assertRedirect();
        $this->assertSame('مبرمج', $me->fresh()->bio);
    }

    public function test_story_viewer_and_archive_render(): void
    {
        $me = $this->user();
        Story::create(['user_id' => $me->id, 'body' => 'ستوري']);

        $this->actingAs($me)->get("/stories/@{$me->username}")->assertOk()->assertSee('ستوري');
        $this->actingAs($me)->get('/stories/archive')->assertOk();
    }

    public function test_repost_toggles_and_notifies(): void
    {
        Notification::fake();

        $author = $this->user();
        $reader = $this->user();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        $this->actingAs($reader)->post("/posts/{$post->id}/repost")->assertRedirect();
        $this->assertDatabaseHas('posts', ['user_id' => $reader->id, 'repost_of_id' => $post->id]);
        Notification::assertSentTo($author, SocialActivity::class);

        $this->actingAs($reader)->post("/posts/{$post->id}/repost")->assertRedirect();
        $this->assertDatabaseMissing('posts', ['user_id' => $reader->id, 'repost_of_id' => $post->id]);
    }

    public function test_only_the_owner_can_delete_a_story(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $story = Story::create(['user_id' => $owner->id, 'body' => 'ستوري']);

        $this->actingAs($other)->delete("/stories/{$story->id}")->assertForbidden();
        $this->actingAs($owner)->delete("/stories/{$story->id}")->assertRedirect();
        $this->assertDatabaseMissing('stories', ['id' => $story->id]);
    }

    public function test_search_finds_posts_and_hashtags_too(): void
    {
        $user = $this->user(['message_privacy' => 'everyone']);
        Post::create(['user_id' => $user->id, 'body' => 'كلام عن الوصفات #طبخ']);

        $this->actingAs($user)->get('/search?q=الوصفات')->assertOk()->assertSee('كلام عن الوصفات');
        $this->actingAs($user)->get('/search?q=طبخ')->assertOk()->assertSee('#طبخ');
    }

    public function test_following_answers_in_the_background(): void
    {
        $me = $this->user(['message_privacy' => 'everyone']);
        $target = $this->user(['message_privacy' => 'everyone']);

        $this->actingAs($me)
            ->postJson('/users/'.$target->id.'/follow')
            ->assertOk()
            ->assertJson(['following' => true]);

        $this->assertTrue($me->fresh()->isFollowing($target));
    }

    public function test_a_name_changes_once_a_month_but_bio_edits_are_free(): void
    {
        $user = User::factory()->create(['name' => 'اسم قديم', 'username' => 'old_handle']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'اسم جديد',
            'username' => 'old_handle',
            'bio' => 'بايو جديد',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
        ])->assertRedirect();

        $this->assertSame('اسم جديد', $user->fresh()->name);
        $this->assertNotNull($user->fresh()->name_changed_at);

        // A second rename inside the cooldown is refused, with an Arabic message.
        $this->actingAs($user->fresh())->put(route('profile.update'), [
            'name' => 'اسم تالت',
            'username' => 'old_handle',
            'bio' => 'بايو تاني',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
        ])->assertSessionHasErrors('name');

        // The whole save is refused so nothing changes behind the user's back.
        $this->assertSame('اسم جديد', $user->fresh()->name);
        $this->assertSame('بايو جديد', $user->fresh()->bio);
    }

    public function test_a_handle_change_waits_for_the_cooldown_too_and_admins_are_exempt(): void
    {
        $user = User::factory()->create(['username' => 'first_handle']);
        $user->forceFill(['name_changed_at' => now()->subDays(5)])->save();

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'username' => 'second_handle',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
        ])->assertSessionHasErrors('name');

        $admin = User::factory()->create(['is_admin' => true, 'username' => 'admin_one']);
        $admin->forceFill(['name_changed_at' => now()->subDay()])->save();

        $this->actingAs($admin)->put(route('profile.update'), [
            'name' => 'اسم الأدمن الجديد',
            'username' => 'admin_two',
            'story_privacy' => 'everyone',
            'message_privacy' => 'everyone',
        ])->assertRedirect();

        $this->assertSame('admin_two', $admin->fresh()->username);
    }
}
