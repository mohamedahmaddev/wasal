<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ChatArchive;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Putting a conversation away works on the phone the way it does on the site. */
class ChatArchiveListTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $token] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_an_archived_conversation_is_flagged_until_a_new_message_arrives(): void
    {
        $me = User::factory()->create();
        $partner = User::factory()->create(['username' => 'arch_partner']);

        Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'قديمة']);

        $row = collect($this->withHeaders($this->headers($me))->getJson('/api/v1/chats')->assertOk()->json('data'))
            ->firstWhere('partner.username', 'arch_partner');
        $this->assertFalse($row['archived']);

        ChatArchive::archive($me, $partner);
        $row = collect($this->withHeaders($this->headers($me))->getJson('/api/v1/chats')->assertOk()->json('data'))
            ->firstWhere('partner.username', 'arch_partner');
        $this->assertTrue($row['archived']);

        // The other person writing brings it back, exactly like the website.
        $this->travel(5)->seconds();
        Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'جديدة']);
        $row = collect($this->withHeaders($this->headers($me))->getJson('/api/v1/chats')->assertOk()->json('data'))
            ->firstWhere('partner.username', 'arch_partner');
        $this->assertFalse($row['archived']);
    }
}
