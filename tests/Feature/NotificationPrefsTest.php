<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use App\Services\InteractionService;
use App\Services\NotificationPrefs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bell can be turned down one kind at a time, on the website and in the app. */
class NotificationPrefsTest extends TestCase
{
    use RefreshDatabase;

    public function test_muting_likes_keeps_the_rest_of_the_bell(): void
    {
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'بوست']);

        app(InteractionService::class)->toggleLike($post, $actor);
        $this->assertSame(1, $owner->fresh()->notifications()->count());

        NotificationPrefs::setMuted($owner, ['likes']);

        app(InteractionService::class)->toggleLike($post, User::factory()->create());
        $this->assertSame(1, $owner->fresh()->notifications()->count());

        app(InteractionService::class)->toggleFollow(User::factory()->create(), $owner);
        $this->assertSame(2, $owner->fresh()->notifications()->count());
    }

    public function test_the_settings_form_saves_which_kinds_are_off(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post(route('settings.notifications'), ['notify_follows' => 1])->assertRedirect();

        $this->assertSame(['likes', 'comments', 'events', 'topics'], NotificationPrefs::muted($me->fresh()));
        $this->actingAs($me)->get('/settings')->assertOk()->assertSee('id="notification-prefs"', false);
    }

    public function test_the_app_reads_and_writes_the_same_prefs(): void
    {
        $me = User::factory()->create();
        [, $plain] = ApiToken::issue($me);
        $app = ['Authorization' => "Bearer $plain"];

        $this->withHeaders($app)->getJson('/api/v1/me/notification-prefs')
            ->assertOk()->assertJsonPath('muted', []);

        $this->withHeaders($app)->putJson('/api/v1/me/notification-prefs', ['muted' => ['likes']])
            ->assertOk()->assertJsonPath('muted', ['likes']);
    }
}
