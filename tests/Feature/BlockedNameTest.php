<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A blocked person's name is drawn ashen, so it reads as gone. */
class BlockedNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_blocked_persons_name_is_greyed_in_the_inbox(): void
    {
        $me = User::factory()->create();
        $gone = User::factory()->create(['name' => 'الاسم المحجوب']);
        $friend = User::factory()->create(['name' => 'صاحب عادي']);

        Message::create(['sender_id' => $gone->id, 'receiver_id' => $me->id, 'body' => 'قديمة']);
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'جديدة']);

        $me->blockedUsers()->attach($gone->id);

        $res = $this->actingAs($me)->get('/chat')->assertOk();

        // The blocked name still shows, but marked as not there.
        $res->assertSee('الاسم المحجوب');
        $res->assertSee('name-gone', false);
        $this->assertSame(1, substr_count((string) $res->getContent(), 'name-gone'));
    }

    public function test_the_name_is_normal_when_nobody_is_blocked(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create(['name' => 'صاحب عادي']);
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'أهلاً']);

        $res = $this->actingAs($me)->get('/chat')->assertOk();

        $res->assertSee('صاحب عادي');
        $this->assertSame(0, substr_count((string) $res->getContent(), 'name-gone'));
    }
}
