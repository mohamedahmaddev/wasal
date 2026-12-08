<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Notifications\SocialActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bell says who did it: each row carries the person's face. */
class NotificationActorTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_api_sends_the_actor_with_each_notification(): void
    {
        $me = User::factory()->create();
        $actor = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara_ahmed']);

        $me->notify(new SocialActivity('سارة أحمد عملت لايك على بوستك', '/posts/1', 'like', $actor->id));

        $this->getJson('/api/v1/notifications', $this->bearer($me))
            ->assertOk()
            ->assertJsonPath('data.0.actor.name', 'سارة أحمد')
            ->assertJsonPath('data.0.actor.username', 'sara_ahmed');
    }

    public function test_a_notification_without_an_actor_still_renders(): void
    {
        $me = User::factory()->create();
        $me->notify(new SocialActivity('حد عمل حاجة على حسابك', '/posts/1', 'like', null));

        $this->getJson('/api/v1/notifications', $this->bearer($me))
            ->assertOk()
            ->assertJsonPath('data.0.actor', null);
    }

    public function test_the_web_bell_shows_the_actors_picture(): void
    {
        $me = User::factory()->create();
        $actor = User::factory()->create(['name' => 'سارة أحمد', 'username' => 'sara_ahmed', 'avatar' => 'avatars/sara.jpg']);

        $me->notify(new SocialActivity('سارة أحمد عملت لايك على بوستك', '/posts/1', 'like', $actor->id));

        $this->actingAs($me)->get('/notifications')
            ->assertOk()
            ->assertSee('rounded-full object-cover', false)
            ->assertSee('سارة أحمد عملت لايك على بوستك', false);
    }

    public function test_many_likes_on_one_post_become_one_row(): void
    {
        $me = User::factory()->create();
        foreach (range(1, 3) as $i) {
            $actor = User::factory()->create(['name' => 'شخص '.$i]);
            $me->notify(new SocialActivity('شخص '.$i.' عمل لايك على بوستك', '/posts/7', 'like', $actor->id));
        }

        $res = $this->getJson('/api/v1/notifications', $this->bearer($me))->assertOk();
        $res->assertJsonCount(1, 'data');
        $res->assertJsonPath('data.0.others', 2);
    }

    public function test_the_web_bell_shows_how_many_others(): void
    {
        $me = User::factory()->create();
        foreach (range(1, 3) as $i) {
            $actor = User::factory()->create(['name' => 'شخص '.$i]);
            $me->notify(new SocialActivity('شخص '.$i.' عمل لايك على بوستك', '/posts/7', 'like', $actor->id));
        }

        $this->actingAs($me)->get('/notifications')
            ->assertOk()
            ->assertSee('و 2 كمان', false);
    }
}
