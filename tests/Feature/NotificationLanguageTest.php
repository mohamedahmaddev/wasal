<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bell speaks the language of whoever is reading it, not the one who acted. */
class NotificationLanguageTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_a_like_arrives_in_the_readers_language(): void
    {
        $me = User::factory()->create();
        $sara = User::factory()->create(['name' => 'Sara']);
        $post = Post::create(['user_id' => $me->id, 'body' => 'x']);

        $this->postJson('/api/v1/posts/'.$post->id.'/like', [], $this->bearer($sara))->assertOk();

        $this->actingAs($me)->withSession(['locale' => 'en'])->get('/notifications')
            ->assertOk()
            ->assertSee('Sara liked your post', false);
    }

    public function test_the_api_sends_the_message_in_the_readers_language(): void
    {
        $me = User::factory()->create();
        $sara = User::factory()->create(['name' => 'Sara']);

        app()->setLocale('ar');
        $me->notify(new SocialActivity(
            message: __(':name بدأ يتابعك ✨', ['name' => 'Sara']),
            url: '/profile/sara',
            kind: 'follow',
            actorId: $sara->id,
            template: ':name بدأ يتابعك ✨',
            vars: ['name' => 'Sara'],
        ));

        app()->setLocale('en');
        $this->getJson('/api/v1/notifications', $this->bearer($me))
            ->assertOk()
            ->assertJsonPath('data.0.message', 'Sara started following you ✨');
    }

    public function test_an_old_row_without_a_template_still_shows_its_words(): void
    {
        $me = User::factory()->create();
        $sara = User::factory()->create(['name' => 'Sara']);

        $me->notify(new SocialActivity(message: 'قديمة من غير قالب', url: '/posts/1', kind: 'like', actorId: $sara->id));

        $this->actingAs($me)->withSession(['locale' => 'en'])->get('/notifications')
            ->assertOk()
            ->assertSee('قديمة من غير قالب', false);
    }
}
