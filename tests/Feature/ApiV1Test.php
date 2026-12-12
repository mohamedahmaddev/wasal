<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    private function challenge(): array
    {
        $c = $this->getJson('/api/v1/auth/challenge')->assertOk()->json();
        [$a, $b] = array_map('intval', explode(' + ', $c['question']));
        $this->travel(4)->seconds();

        return ['challenge' => $c['challenge'], 'captcha' => $a + $b];
    }

    private function login(User $user, string $password = 'password'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => $password] + $this->challenge());
    }

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_login_returns_a_token_that_opens_me_and_logout_revokes_it(): void
    {
        $user = User::factory()->create();
        $res = $this->login($user)->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'username']]);
        $token = $res->json('token');
        $this->assertStringStartsWith('wsl_', $token);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => $token]);   // only the hash is stored

        $h = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/v1/me', $h)->assertOk()->assertJsonPath('data.username', $user->username);
        $this->postJson('/api/v1/auth/logout', [], $h)->assertOk();
        $this->getJson('/api/v1/me', $h)->assertUnauthorized();
    }

    public function test_login_needs_the_math_check_the_wait_and_a_fresh_challenge(): void
    {
        $user = User::factory()->create();
        $c = $this->getJson('/api/v1/auth/challenge')->json();
        [$a, $b] = array_map('intval', explode(' + ', $c['question']));

        // too fast
        $this->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => 'password', 'challenge' => $c['challenge'], 'captcha' => $a + $b])->assertStatus(422);

        $this->travel(4)->seconds();
        // wrong answer
        $this->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => 'password', 'challenge' => $c['challenge'], 'captcha' => $a + $b + 1])->assertStatus(422);
        // right answer works once, then the same challenge is dead
        $ok = ['login' => $user->username, 'password' => 'password', 'challenge' => $c['challenge'], 'captcha' => $a + $b];
        $this->postJson('/api/v1/auth/login', $ok)->assertOk();
        $this->postJson('/api/v1/auth/login', $ok)->assertStatus(422);
        // a forged challenge
        $this->postJson('/api/v1/auth/login', ['challenge' => 'x', 'captcha' => 1, 'login' => 'a', 'password' => 'b'])->assertStatus(422);
        // the honeypot
        $this->postJson('/api/v1/auth/login', ['website' => 'x'] + $this->challenge() + ['login' => $user->username, 'password' => 'password'])->assertStatus(422);
    }

    public function test_wrong_passwords_lock_the_account_for_a_while(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->login($user, 'nope')->assertStatus(422);
        }
        $this->login($user, 'password')->assertStatus(429);
    }

    public function test_endpoints_need_a_token(): void
    {
        foreach (['me', 'feed', 'chats', 'counts', 'notifications'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertUnauthorized();
        }
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer wsl_fake'])->assertUnauthorized();
    }

    public function test_an_expired_token_is_refused(): void
    {
        $user = User::factory()->create();
        [$row, $plain] = ApiToken::issue($user);
        $row->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
    }

    public function test_posting_liking_commenting_and_reading_a_profile(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $h = $this->bearer($me);

        $post = $this->postJson('/api/v1/posts', ['body' => 'أول بوست من التطبيق'], $h)->assertCreated()->json('data');
        $this->assertSame($me->username, $post['author']['username']);

        $this->postJson('/api/v1/posts/'.$post['id'].'/like', [], $h)->assertOk()->assertJson(['liked' => true, 'count' => 1]);
        $c = $this->postJson('/api/v1/posts/'.$post['id'].'/comments', ['body' => 'تعليق'], $h)->assertCreated()->json('data');
        $reply = $this->postJson('/api/v1/posts/'.$post['id'].'/comments', ['body' => 'رد', 'parent_id' => $c['id']], $h)
            ->assertCreated()->assertJsonPath('data.parent_id', $c['id'])->json('data');
        // A reply can be answered again: the thread keeps its depth and says who is answered.
        $this->postJson('/api/v1/posts/'.$post['id'].'/comments', ['body' => 'رد على الرد', 'parent_id' => $reply['id']], $h)
            ->assertCreated()->assertJsonPath('data.parent_id', $reply['id']);
        $rows = $this->getJson('/api/v1/posts/'.$post['id'].'/comments', $h)->assertOk()->assertJsonCount(3, 'data')->json('data');
        $this->assertSame($reply['author']['username'], $rows[2]['reply_to']);
        $this->getJson('/api/v1/posts/'.$post['id'], $h)->assertOk()->assertJsonPath('data.likes', 1)->assertJsonPath('data.liked_by_me', true);
        $this->getJson('/api/v1/feed', $h)->assertOk()->assertJsonStructure(['data', 'page', 'has_more']);
        $this->getJson('/api/v1/users/'.$me->username, $h)->assertOk()->assertJsonPath('data.is_me', true);
        $this->postJson('/api/v1/users/'.$other->username.'/follow', [], $h)->assertOk()->assertJson(['following' => true]);
        $this->postJson('/api/v1/posts', ['body' => ''], $h)->assertStatus(422);
    }

    public function test_blocked_people_are_hidden(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $other->id, 'body' => 'x']);
        $me->blockedUsers()->attach($other->id);

        $this->getJson('/api/v1/users/'.$other->username, $this->bearer($me))->assertNotFound();
        $this->getJson('/api/v1/posts/'.$post->id, $this->bearer($me))->assertNotFound();
    }

    public function test_chat_send_list_edit_and_counts(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $you = User::factory()->create(['message_privacy' => 'everyone']);
        $mine = $this->bearer($me);
        $yours = $this->bearer($you);

        $m = $this->postJson('/api/v1/chats/'.$you->username.'/messages', ['body' => 'أهلا', 'client_id' => 'abc'], $mine)->assertCreated()->json('data');
        $this->postJson('/api/v1/chats/'.$you->username.'/messages', ['body' => 'أهلا', 'client_id' => 'abc'], $mine)->assertCreated()->assertJsonPath('data.id', $m['id']);
        $this->assertSame(1, Message::count());

        $this->getJson('/api/v1/counts', $yours)->assertOk()->assertJsonPath('messages', 1);
        $this->getJson('/api/v1/chats', $yours)->assertOk()->assertJsonPath('data.0.unread', 1);

        $list = $this->getJson('/api/v1/chats/'.$me->username.'/messages', $yours)->assertOk()->json('data');
        $this->assertFalse($list[0]['mine']);
        $this->getJson('/api/v1/counts', $yours)->assertJsonPath('messages', 0);

        $this->putJson('/api/v1/chats/'.$you->username.'/messages/'.$m['id'], ['body' => 'أهلا يا صاحبي'], $mine)->assertOk()->assertJsonPath('data.edited', true);
        $this->putJson('/api/v1/chats/'.$me->username.'/messages/'.$m['id'], ['body' => 'خدعة'], $yours)->assertNotFound();
        $this->assertSame('أهلا يا صاحبي', Message::first()->body);
        $seen = $this->getJson('/api/v1/chats/'.$you->username.'/messages', $mine)->assertOk()->json('data');
        $this->assertTrue($seen[0]['read']);
    }

    public function test_notifications_list_and_mark_read(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'x']);
        $this->postJson('/api/v1/posts/'.$post->id.'/like', [], $this->bearer($other))->assertOk();

        $h = $this->bearer($me);
        $this->getJson('/api/v1/notifications', $h)->assertOk()->assertJsonPath('data.0.read', false);
        $this->postJson('/api/v1/notifications/read', [], $h)->assertOk();
        $this->getJson('/api/v1/counts', $h)->assertJsonPath('notifications', 0);
    }

    public function test_register_creates_an_account_and_returns_a_token(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'مستخدم جديد',
            'username' => 'new_mobile_user',
            'email' => 'new_mobile_user@example.test',
            'password' => 'secret-pass-123',
        ] + $this->challenge())->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'username']]);

        $this->assertDatabaseHas('users', ['username' => 'new_mobile_user']);
        $h = ['Authorization' => 'Bearer '.$res->json('token')];
        $this->getJson('/api/v1/me', $h)->assertOk()->assertJsonPath('data.username', 'new_mobile_user');
    }

    public function test_register_needs_the_math_check_and_a_unique_username(): void
    {
        User::factory()->create(['username' => 'taken_name']);
        $this->postJson('/api/v1/auth/register', [
            'name' => 'x', 'username' => 'taken_name', 'email' => 'x@example.test', 'password' => 'secret-pass-123',
            'challenge' => 'nope', 'captcha' => 1,
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'x', 'username' => 'taken_name', 'email' => 'x@example.test', 'password' => 'secret-pass-123',
        ] + $this->challenge())->assertStatus(422)->assertJsonValidationErrors('username');
    }

    public function test_owner_can_delete_a_post_and_a_comment_but_a_stranger_cannot(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست للاختبار']);
        $comment = $post->comments()->create(['user_id' => $owner->id, 'body' => 'hi']);

        $this->deleteJson("/api/v1/posts/{$post->id}", [], $this->bearer($other))->assertForbidden();
        $this->deleteJson("/api/v1/posts/{$post->id}/comments/{$comment->id}", [], $this->bearer($other))->assertForbidden();

        $this->deleteJson("/api/v1/posts/{$post->id}/comments/{$comment->id}", [], $this->bearer($owner))
            ->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);

        $this->deleteJson("/api/v1/posts/{$post->id}", [], $this->bearer($owner))->assertOk();
        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
    }

    public function test_chat_accepts_an_image_and_a_voice_note_and_the_sender_can_delete(): void
    {
        Storage::fake('public');
        $a = User::factory()->create();
        $b = User::factory()->create();
        $h = $this->bearer($a);

        $image = $this->post("/api/v1/chats/{$b->username}/messages", [
            'image' => UploadedFile::fake()->image('photo.jpg', 40, 40),
        ], array_merge($h, ['Accept' => 'application/json']))->assertCreated()->json();
        $this->assertNotNull($image['data']['image']);

        $voice = $this->post("/api/v1/chats/{$b->username}/messages", [
            'audio' => UploadedFile::fake()->create('note.m4a', 60, 'audio/mp4'),
        ], array_merge($h, ['Accept' => 'application/json']))->assertCreated()->json();
        $this->assertSame('voice', $voice['data']['kind']);
        $this->assertNotNull($voice['data']['audio']);

        $this->deleteJson("/api/v1/chats/{$b->username}/messages/{$voice['data']['id']}", [], $h)
            ->assertOk()->assertJsonPath('data.deleted', true);

        $stranger = $this->bearer(User::factory()->create());
        $this->deleteJson("/api/v1/chats/{$b->username}/messages/{$image['data']['id']}", [], $stranger)->assertNotFound();
    }

    public function test_a_chat_message_can_be_a_video_clip(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $res = $this->post('/api/v1/chats/'.$other->username.'/messages', [
            'video' => UploadedFile::fake()->create('clip.mp4', 900, 'video/mp4'),
        ], $this->bearer($me))->assertCreated();

        $res->assertJsonPath('data.kind', 'video');
        $this->assertNotNull($res->json('data.video'));
        $this->assertNull($res->json('data.image'));
        $this->assertSame('🎬 فيديو', \App\Models\Message::first()->snippet());
    }

    public function test_a_comment_can_be_a_voice_note(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $post = Post::create(['user_id' => $user->id, 'body' => 'بوست للاختبار']);

        $res = $this->post("/api/v1/posts/{$post->id}/comments", [
            'audio' => UploadedFile::fake()->create('reply.m4a', 30, 'audio/mp4'),
        ], array_merge($this->bearer($user), ['Accept' => 'application/json']))->assertCreated()->json();

        $this->assertNotNull($res['data']['audio']);
        $this->assertNull($res['data']['body']);
    }

    public function test_search_finds_people_and_posts(): void
    {
        $me = User::factory()->create();
        $target = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara_search']);
        Post::create(['user_id' => $target->id, 'body' => 'كلام عن البحر والرحلات']);

        $h = $this->bearer($me);
        $res = $this->getJson('/api/v1/search?q='.urlencode('سارة'), $h)->assertOk()->json();
        $this->assertNotEmpty($res['users']);

        $res = $this->getJson('/api/v1/search?q='.urlencode('البحر'), $h)->assertOk()->json();
        $this->assertNotEmpty($res['posts']);

        $short = $this->getJson('/api/v1/search?q='.urlencode('س'), $h)->assertOk()->json();
        $this->assertSame([], $short['users']);
    }

    public function test_a_post_can_be_saved_and_listed(): void
    {
        $me = User::factory()->create();
        $post = Post::create(['user_id' => $me->id, 'body' => 'بوست للحفظ']);
        $h = $this->bearer($me);

        $this->postJson("/api/v1/posts/{$post->id}/save", [], $h)->assertOk()->assertJson(['saved' => true]);
        $this->getJson('/api/v1/saved', $h)->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/posts/{$post->id}/save", [], $h)->assertOk()->assertJson(['saved' => false]);
        $this->getJson('/api/v1/saved', $h)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_profile_name_bio_and_avatar_can_be_updated_from_the_app(): void
    {
        Storage::fake('public');
        $me = User::factory()->create(['bio' => 'قديم']);

        $res = $this->post('/api/v1/me/update', [
            'name' => 'اسم جديد',
            'bio' => 'بايو جديد',
            'avatar' => UploadedFile::fake()->image('me.jpg', 60, 60),
        ], array_merge($this->bearer($me), ['Accept' => 'application/json']))->assertOk()->json();

        $this->assertSame('اسم جديد', $res['data']['name']);
        $this->assertSame('بايو جديد', $res['data']['bio']);
        $this->assertNotNull($res['data']['avatar']);
        $this->assertDatabaseHas('users', ['id' => $me->id, 'name' => 'اسم جديد']);
    }

    public function test_message_reactions_reply_quote_and_typing(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $ha = $this->bearer($a);

        $first = $this->postJson("/api/v1/chats/{$b->username}/messages", ['body' => 'أصل الرسالة'], $ha)->assertCreated()->json('data');
        $reply = $this->postJson("/api/v1/chats/{$b->username}/messages", [
            'body' => 'رد عليها',
            'reply_to_id' => $first['id'],
        ], $ha)->assertCreated()->json('data');
        $this->assertSame($first['id'], $reply['reply_to_id']);
        $this->assertSame('أصل الرسالة', $reply['reply_to']['snippet']);

        $reacted = $this->postJson("/api/v1/chats/{$b->username}/messages/{$first['id']}/react", ['emoji' => '❤️'], $ha)
            ->assertOk()->json('data');
        $this->assertCount(1, $reacted['reactions']);
        $this->assertSame('❤️', $reacted['reactions'][0]['emoji']);

        // the same emoji again takes it back
        $again = $this->postJson("/api/v1/chats/{$b->username}/messages/{$first['id']}/react", ['emoji' => '❤️'], $ha)
            ->assertOk()->json('data');
        $this->assertCount(0, $again['reactions']);

        $this->postJson("/api/v1/chats/{$b->username}/typing", [], $ha)->assertOk();
        $hb = $this->bearer($b);
        $this->getJson("/api/v1/chats/{$a->username}/typing", $hb)->assertOk()->assertJson(['typing' => true]);
        $this->getJson("/api/v1/chats/{$b->username}/typing", $hb)->assertOk()->assertJson(['typing' => false]);
    }

    public function test_a_blocked_person_cannot_mark_themselves_as_typing(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $b->blockedUsers()->attach($a->id);

        $this->postJson("/api/v1/chats/{$b->username}/typing", [], $this->bearer($a))->assertForbidden();
        $this->getJson("/api/v1/chats/{$a->username}/typing", $this->bearer($b))->assertOk()->assertJson(['typing' => false]);
    }
}
