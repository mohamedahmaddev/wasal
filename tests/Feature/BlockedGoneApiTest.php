<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The app needs the same signal the website uses to grey a blocked name. */
class BlockedGoneApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_apps_inbox_marks_a_blocked_partner_as_gone(): void
    {
        $me = User::factory()->create();
        $gone = User::factory()->create(['name' => 'محجوب']);
        $friend = User::factory()->create(['name' => 'صاحب']);

        Message::create(['sender_id' => $gone->id, 'receiver_id' => $me->id, 'body' => 'قديم']);
        Message::create(['sender_id' => $friend->id, 'receiver_id' => $me->id, 'body' => 'جديد']);
        $me->blockedUsers()->attach($gone->id);

        [, $token] = ApiToken::issue($me);

        $rows = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/chats')->assertOk()->json('data');

        $byName = collect($rows)->keyBy(fn ($r) => $r['partner']['name']);

        $this->assertTrue($byName['محجوب']['partner']['gone'], 'blocked partner is marked gone');
        $this->assertFalse($byName['صاحب']['partner']['gone'], 'a normal partner is not');
    }
}
