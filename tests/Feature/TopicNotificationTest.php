<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\User;
use App\Services\NotificationPrefs;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The bell should say when a topic you follow got a new post. */
class TopicNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function followTag(User $user, string $tag): void
    {
        Hashtag::firstOrCreate(['name' => $tag])->followers()->attach($user->id);
    }

    public function test_following_a_topic_sends_a_note_when_someone_posts_in_it(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $this->followTag($me, 'كورة');

        $this->actingAs($author)->post('/posts', ['body' => 'ماتش النهاردة #كورة كان حلو'])->assertRedirect();

        $this->assertSame(1, $me->fresh()->notifications()->count());
        $this->assertStringContainsString('كورة', $me->fresh()->notifications()->first()->data['message']);
        // The author wrote it: no note for them.
        $this->assertSame(0, $author->fresh()->notifications()->count());
    }

    public function test_someone_who_does_not_follow_the_topic_hears_nothing(): void
    {
        $stranger = User::factory()->create();
        $author = User::factory()->create();
        Hashtag::firstOrCreate(['name' => 'كورة']);

        $this->actingAs($author)->post('/posts', ['body' => 'كلام عن #كورة'])->assertRedirect();

        $this->assertSame(0, $stranger->fresh()->notifications()->count());
    }

    public function test_two_followed_tags_in_one_post_ring_once(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $this->followTag($me, 'كورة');
        $this->followTag($me, 'مصر');

        $this->actingAs($author)->post('/posts', ['body' => 'كلام عن #كورة و #مصر'])->assertRedirect();

        $this->assertSame(1, $me->fresh()->notifications()->count());
    }

    public function test_turning_topics_off_keeps_the_bell_quiet(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $this->followTag($me, 'كورة');
        NotificationPrefs::setMuted($me, ['topics']);

        $this->actingAs($author)->post('/posts', ['body' => 'كلام عن #كورة'])->assertRedirect();

        $this->assertSame(0, $me->fresh()->notifications()->count());
    }

    public function test_a_follower_who_blocked_the_author_is_not_told(): void
    {
        $me = User::factory()->create();
        $author = User::factory()->create();
        $this->followTag($me, 'كورة');
        DB::table('blocks')->insert([
            'blocker_id' => $me->id,
            'blocked_id' => $author->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($author)->post('/posts', ['body' => 'كلام عن #كورة'])->assertRedirect();

        $this->assertSame(0, $me->fresh()->notifications()->count());
    }
}
