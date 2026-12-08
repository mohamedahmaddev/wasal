<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventEditTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $host): Event
    {
        return Event::create([
            'user_id' => $host->id,
            'title' => 'قعدة الأصحاب',
            'place' => 'القهوة',
            'starts_at' => now()->addDay(),
            'privacy' => 'public',
        ]);
    }

    public function test_the_host_opens_the_form_filled_with_what_is_there(): void
    {
        $host = User::factory()->create(['username' => 'edit_host']);
        $event = $this->event($host);

        $this->actingAs($host)
            ->get(route('events.edit', $event))
            ->assertOk()
            ->assertSee('قعدة الأصحاب')
            ->assertSee('القهوة')
            ->assertSee('احفظ التعديل');
    }

    public function test_someone_else_cannot_edit_it(): void
    {
        $host = User::factory()->create(['username' => 'edit_owner']);
        $other = User::factory()->create(['username' => 'edit_other']);
        $event = $this->event($host);

        $this->actingAs($other)->get(route('events.edit', $event))->assertForbidden();
        $this->actingAs($other)
            ->put(route('events.update', $event), ['title' => 'اسم تاني', 'starts_at' => now()->addDays(2)->toDateTimeString()])
            ->assertForbidden();

        $this->assertSame('قعدة الأصحاب', $event->fresh()->title);
    }

    public function test_the_host_changes_the_title_and_the_time(): void
    {
        $host = User::factory()->create(['username' => 'edit_changes']);
        $event = $this->event($host);
        $newTime = now()->addDays(3)->startOfHour();

        $this->actingAs($host)
            ->put(route('events.update', $event), [
                'title' => 'قعدة الأصحاب (الميعاد اتغير)',
                'place' => 'مكان تاني',
                'starts_at' => $newTime->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('events.show', $event));

        $event->refresh();
        $this->assertSame('قعدة الأصحاب (الميعاد اتغير)', $event->title);
        $this->assertSame('مكان تاني', $event->place);
        $this->assertSame($newTime->format('Y-m-d H:i'), $event->starts_at->format('Y-m-d H:i'));

        $this->actingAs($host)
            ->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('قعدة الأصحاب (الميعاد اتغير)');
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $host = User::factory()->create(['username' => 'edit_guest']);
        $event = $this->event($host);

        $this->get(route('events.edit', $event))->assertRedirect(route('login'));
    }

    public function test_the_app_can_change_an_event_too(): void
    {
        $host = User::factory()->create(['username' => 'edit_api_host']);
        $stranger = User::factory()->create(['username' => 'edit_api_stranger']);
        $event = $this->event($host);

        $bearer = function (User $who) {
            [, $plain] = ApiToken::issue($who);

            return ['Authorization' => 'Bearer '.$plain];
        };

        $this->withHeaders($bearer($host))
            ->putJson('/api/v1/events/'.$event->id, [
                'title' => 'قعدة اتعدلت من التطبيق',
                'starts_at' => now()->addDays(2)->toIso8601String(),
                'privacy' => 'private',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'قعدة اتعدلت من التطبيق')
            ->assertJsonPath('data.privacy', 'private');

        $this->withHeaders($bearer($stranger))
            ->putJson('/api/v1/events/'.$event->id, [
                'title' => 'محاولة',
                'starts_at' => now()->addDays(3)->toIso8601String(),
            ])
            ->assertForbidden();
    }
}
