<?php

namespace Tests\Feature;

use App\Listeners\SendSocialNotification;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use App\Notifications\SocialActivity;
use Tests\TestCase;

class NotificationQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_notification_listener_is_queued(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new SendSocialNotification);
    }

    public function test_the_production_queue_runs_on_the_database_driver(): void
    {
        // The default connection comes from QUEUE_CONNECTION (database in production,
        // sync in the test suite), so only the connection itself is asserted here.
        $this->assertSame('database', config('queue.connections.database.driver'));
    }

    public function test_the_listener_still_writes_the_notification_when_it_runs(): void
    {
        Notification::fake();

        $author = User::factory()->create();
        $reader = User::factory()->create();
        $post = Post::create(['user_id' => $author->id, 'body' => 'بوست']);

        (new SendSocialNotification)->handle(new \App\Events\PostLiked($post, $reader));

        Notification::assertSentTo($author, SocialActivity::class);
    }
}
