<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use App\Repositories\Contracts\HashtagRepositoryInterface;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\PostRepositoryInterface;
use App\Repositories\Contracts\StoryRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\HashtagRepository;
use App\Repositories\Eloquent\MessageRepository;
use App\Repositories\Eloquent\PostRepository;
use App\Repositories\Eloquent\StoryRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_container_binds_every_interface_to_its_eloquent_implementation(): void
    {
        $this->assertInstanceOf(PostRepository::class, app(PostRepositoryInterface::class));
        $this->assertInstanceOf(UserRepository::class, app(UserRepositoryInterface::class));
        $this->assertInstanceOf(MessageRepository::class, app(MessageRepositoryInterface::class));
        $this->assertInstanceOf(StoryRepository::class, app(StoryRepositoryInterface::class));
        $this->assertInstanceOf(HashtagRepository::class, app(HashtagRepositoryInterface::class));
    }

    public function test_timeline_only_returns_posts_from_people_you_follow(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $stranger = User::factory()->create();

        $me->following()->attach($friend->id);

        $mine = Post::create(['user_id' => $me->id, 'body' => 'mine']);
        $theirs = Post::create(['user_id' => $friend->id, 'body' => 'friend']);
        Post::create(['user_id' => $stranger->id, 'body' => 'stranger']);

        $ids = app(PostRepositoryInterface::class)->timelineFor($me)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $ids);
    }

    public function test_message_repository_lists_partners_and_counts_unread(): void
    {
        $me = User::factory()->create();
        $a = User::factory()->create();
        $b = User::factory()->create();

        Message::create(['sender_id' => $a->id, 'receiver_id' => $me->id, 'body' => 'hi']);
        Message::create(['sender_id' => $me->id, 'receiver_id' => $b->id, 'body' => 'yo']);

        $repo = app(MessageRepositoryInterface::class);

        $this->assertEqualsCanonicalizing([$a->id, $b->id], $repo->partnerIds($me)->all());
        $this->assertSame(1, $repo->unreadCountFor($me));
        $this->assertSame(1, $repo->unreadFrom($a, $me));
        $this->assertNotNull($repo->lastBetween($me, $a));

        $repo->markRead($a, $me);
        $this->assertSame(0, $repo->unreadCountFor($me));
    }

    public function test_hashtag_repository_orders_by_post_count(): void
    {
        $user = User::factory()->create();
        $posts = app(PostRepositoryInterface::class);

        foreach (['php', 'php', 'laravel'] as $tag) {
            $post = $posts->create($user, ['body' => "test #{$tag}"]);
            $posts->syncHashtags($post, [$tag]);
        }

        $trending = app(HashtagRepositoryInterface::class)->trending(2);

        $this->assertSame('php', $trending->first()->name);
        $this->assertSame(2, $trending->first()->posts_count);
    }
}
