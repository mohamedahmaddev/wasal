<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Events\NotificationCreated;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The suite broadcasts through the null driver. The auth endpoint still
        // has to sign a channel token, so give it a driver that can sign.
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'test-key',
            'broadcasting.connections.pusher.secret' => 'test-secret',
            'broadcasting.connections.pusher.app_id' => 'test-app',
            'broadcasting.connections.pusher.options' => [
                'cluster' => 'mt1',
                'host' => '127.0.0.1',
                'port' => 6001,
                'scheme' => 'http',
                'useTLS' => false,
            ],
        ]);

        // routes/channels.php registers its closures on whichever driver was the
        // default when it loaded, so re-register them on the driver set above.
        require base_path('routes/channels.php');
    }

    private function authChannel(User $user, string $channel)
    {
        return $this->actingAs($user)->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $channel,
        ]);
    }

    public function test_a_user_can_subscribe_to_their_own_chat_and_notification_channels(): void
    {
        $user = User::factory()->create();

        $this->authChannel($user, 'private-chat.'.$user->id)->assertOk();
        $this->authChannel($user, 'private-user.'.$user->id)->assertOk();
    }

    public function test_a_user_cannot_subscribe_to_someone_elses_channels(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->authChannel($user, 'private-chat.'.$other->id)->assertForbidden();
        $this->authChannel($user, 'private-user.'.$other->id)->assertForbidden();
    }

    public function test_sending_a_message_broadcasts_to_both_sides_of_the_chat(): void
    {
        Event::fake([MessageSent::class]);

        $sender = User::factory()->create(['message_privacy' => 'everyone']);
        $receiver = User::factory()->create(['message_privacy' => 'everyone']);

        $this->actingAs($sender)
            ->post('/chat/@'.$receiver->username, ['body' => 'سلام'])
            ->assertRedirect();

        $message = Message::firstWhere('sender_id', $sender->id);
        $this->assertNotNull($message);

        Event::assertDispatched(MessageSent::class, function (MessageSent $event) use ($message) {
            $channels = array_map(fn ($channel) => $channel->name, $event->broadcastOn());

            return $event->message->is($message)
                && $channels === ['private-chat.'.$message->receiver_id, 'private-chat.'.$message->sender_id];
        });
    }

    public function test_the_broadcast_payload_carries_what_the_ui_needs_to_append_a_row(): void
    {
        $sender = User::factory()->create();
        $receiver = User::factory()->create();
        $message = Message::create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'body' => 'رسالة جديدة',
        ]);

        $payload = (new MessageSent($message))->broadcastWith();

        $this->assertSame($message->id, $payload['id']);
        $this->assertSame($sender->id, $payload['sender_id']);
        $this->assertSame($receiver->id, $payload['receiver_id']);
        $this->assertSame('رسالة جديدة', $payload['body']);
        $this->assertNull($payload['image']);
        $this->assertArrayHasKey('created_at', $payload);
        $this->assertArrayHasKey('read_at', $payload);
    }

    public function test_a_notification_broadcasts_on_the_owners_private_channel(): void
    {
        $event = new NotificationCreated(7, 'عندك إشعار', '/posts/1', 3);

        $this->assertSame('private-user.7', $event->broadcastOn()[0]->name);
        $this->assertSame([
            'message' => 'عندك إشعار',
            'url' => '/posts/1',
            'unread_count' => 3,
        ], $event->broadcastWith());
    }

    public function test_the_notification_event_fires_when_someone_likes_a_post(): void
    {
        Event::fake([NotificationCreated::class]);

        $author = User::factory()->create();
        $reader = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        $this->actingAs($reader)->post("/posts/{$post->id}/like");

        Event::assertDispatched(NotificationCreated::class, fn (NotificationCreated $event) => $event->userId === $author->id);
    }

    public function test_the_chat_page_renders_with_the_shared_socket_wiring(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);
        Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'أهلاً']);

        $this->actingAs($me)
            ->get('/chat/@'.$partner->username)
            ->assertOk()
            ->assertSee('id="messages"', false)
            ->assertSee('window.wasal', false)
            ->assertSee('data-msg-id', false);
    }

    public function test_the_poller_gets_204_when_nothing_is_new(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);
        $message = Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'قديمة']);

        $this->actingAs($me)
            ->get("/chat/@{$partner->username}/messages?after={$message->id}")
            ->assertNoContent();
    }

    public function test_the_poller_gets_only_the_messages_after_its_cursor(): void
    {
        $me = User::factory()->create(['message_privacy' => 'everyone']);
        $partner = User::factory()->create(['message_privacy' => 'everyone']);
        $old = Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'قديمة']);
        Message::create(['sender_id' => $partner->id, 'receiver_id' => $me->id, 'body' => 'جديدة']);

        $this->actingAs($me)
            ->get("/chat/@{$partner->username}/messages?after={$old->id}")
            ->assertOk()
            ->assertSee('جديدة')
            ->assertDontSee('قديمة');
    }
}
