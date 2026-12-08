<?php

namespace Tests\Feature;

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
}
