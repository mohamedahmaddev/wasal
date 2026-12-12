<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use App\Support\PerRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The inbox asked the database two questions per conversation, and the database
 * lives on another server. A list of chats must cost the same however many
 * conversations it holds.
 */
class InboxQueriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A web request keeps these answers for its whole life; a test does not
        // unless it says so.
        PerRequest::$allowInConsole = true;
    }

    protected function tearDown(): void
    {
        PerRequest::$allowInConsole = false;
        parent::tearDown();
    }

    private function conversations(User $me, int $count): void
    {
        foreach (User::factory()->count($count)->create() as $other) {
            Message::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'body' => 'هاي']);
            Message::create(['sender_id' => $me->id, 'receiver_id' => $other->id, 'body' => 'أهلا']);
        }
    }

    public function test_the_chat_list_does_not_run_queries_per_conversation(): void
    {
        $me = User::factory()->create();
        $this->conversations($me, 8);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($me)->get('/chat')->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(26, $count, "8 conversations took $count queries");
    }

    public function test_the_app_chat_list_does_not_run_queries_per_conversation(): void
    {
        $me = User::factory()->create();
        $this->conversations($me, 8);
        [, $token] = ApiToken::issue($me);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/chats')
            ->assertOk()
            ->assertJsonCount(8, 'data');

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(26, $count, "8 conversations took $count queries");
    }

    public function test_the_newest_message_and_the_unread_count_are_still_right(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Message::create(['sender_id' => $me->id, 'receiver_id' => $other->id, 'body' => 'قديم']);
        Message::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'body' => 'جديد']);
        Message::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'body' => 'أجدد']);

        [, $token] = ApiToken::issue($me);

        $row = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/chats')
            ->assertOk()
            ->json('data.0');

        $this->assertSame('أجدد', $row['last']['snippet']);
        $this->assertSame(2, $row['unread']);
    }
}
