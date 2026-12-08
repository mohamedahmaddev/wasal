<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A new account lands on an empty home page. The first-steps card gives it four
 * small, finishable things to do instead of nothing, and stays out of the way
 * once they are done or the person hides it.
 */
class FirstStepsTest extends TestCase
{
    use RefreshDatabase;

    private function me(): User
    {
        return User::factory()->create(['name' => 'مريم تجربة', 'username' => 'maryam_steps']);
    }

    public function test_a_new_account_sees_the_card_on_the_feed(): void
    {
        $me = $this->me();

        $this->actingAs($me)->get('/')->assertOk()
            ->assertSee('خطواتك الأولى')
            ->assertSee('حط صورة شخصية')
            ->assertSee('تابع ٣ ناس يعنولك')
            ->assertSee('خلصت 0 من 4');
    }

    public function test_the_card_goes_away_once_every_step_is_done(): void
    {
        $me = $this->me();
        $me->forceFill(['avatar' => 'avatars/me.jpg', 'bio' => 'مهندسة'])->save();
        $me->following()->attach(User::factory()->count(3)->create()->pluck('id')->all());
        Post::create(['user_id' => $me->id, 'body' => 'أول بوست']);

        $this->actingAs($me)->get('/')->assertOk()->assertDontSee('خطواتك الأولى');
    }

    public function test_hiding_and_restoring_the_card(): void
    {
        $me = $this->me();

        $this->actingAs($me)->post(route('first-steps.hide'))->assertRedirect();
        $this->assertNotNull($me->fresh()->first_steps_hidden_at);
        // The flash message mentions the card by name, so check the card itself.
        $this->actingAs($me)->get('/')->assertOk()->assertDontSee('id="first-steps"', false);

        $this->actingAs($me)->post(route('first-steps.restore'))->assertRedirect();
        $this->actingAs($me)->get('/')->assertOk()->assertSee('id="first-steps"', false);
    }

    public function test_settings_offers_to_bring_the_card_back(): void
    {
        $me = $this->me();

        $this->actingAs($me)->get('/settings')->assertOk()->assertDontSee('id="first-steps-setting"', false);

        $this->actingAs($me)->post(route('first-steps.hide'))->assertRedirect();

        $this->actingAs($me)->get('/settings')->assertOk()
            ->assertSee('id="first-steps-setting"', false)
            ->assertSee('رجّع خطواتك الأولى');
    }

    public function test_the_app_reads_and_hides_the_checklist(): void
    {
        $me = $this->me();
        [, $plain] = ApiToken::issue($me);
        $app = ['Authorization' => "Bearer $plain"];

        $this->withHeaders($app)->getJson('/api/v1/me/first-steps')->assertOk()
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.done', 0)
            ->assertJsonPath('data.hidden', false)
            ->assertJsonPath('data.steps.0.key', 'photo');

        $this->withHeaders($app)->putJson('/api/v1/me/first-steps/hidden', ['hidden' => true])
            ->assertOk()->assertJsonPath('hidden', true);

        $this->withHeaders($app)->getJson('/api/v1/me/first-steps')->assertOk()
            ->assertJsonPath('data.hidden', true);
    }
}
