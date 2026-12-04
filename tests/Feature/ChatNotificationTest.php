<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_message_rings_the_recipients_bell_once(): void
    {
        $me = User::factory()->create(['name' => 'محمد']);
        $other = User::factory()->create(['username' => 'sara_x']);

        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'إزيك'])->assertOk();

        $this->assertSame(1, $other->fresh()->notifications()->count());
    }

    public function test_a_burst_of_messages_does_not_pile_up(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'sara_x']);

        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'أول رسالة'])->assertOk();
        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'تاني رسالة'])->assertOk();

        // Still unread from the first one: one bell entry is enough.
        $this->assertSame(1, $other->fresh()->notifications()->count());
    }

    public function test_a_new_message_after_reading_rings_again(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'sara_x']);

        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'أول رسالة'])->assertOk();
        $other->fresh()->unreadNotifications()->update(['read_at' => now()]);

        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'رسالة تانية'])->assertOk();

        $this->assertSame(2, $other->fresh()->notifications()->count());
    }

    public function test_a_replayed_send_does_not_ring_twice(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'sara_x']);

        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'مرة واحدة', 'client_id' => 'abc-123'])->assertOk();
        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'مرة واحدة', 'client_id' => 'abc-123'])->assertOk();

        $this->assertSame(1, $other->fresh()->notifications()->count());
    }

    public function test_you_do_not_get_a_notification_for_your_own_message(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create(['username' => 'sara_x']);

        $this->actingAs($me)->postJson('/chat/@sara_x', ['body' => 'كلامي أنا'])->assertOk();

        $this->assertSame(0, $me->fresh()->notifications()->count());
    }
}
