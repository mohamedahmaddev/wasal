<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MentionTest extends TestCase
{
    use RefreshDatabase;

    private function people(): array
    {
        return [
            User::factory()->create(['name' => 'محمد', 'username' => 'mohamed']),
            User::factory()->create(['name' => 'سارة', 'username' => 'sara_x']),
        ];
    }

    public function test_a_post_that_names_someone_rings_their_bell(): void
    {
        [$me, $sara] = $this->people();

        $this->actingAs($me)->post('/posts', ['body' => 'يلا يا @sara_x نتقابل'])->assertRedirect();

        $this->assertSame(1, $sara->fresh()->notifications()->count());
        $this->assertStringContainsString('ذكرك', $sara->fresh()->notifications()->first()->data['message']);
    }

    public function test_the_name_becomes_a_link_to_the_profile(): void
    {
        [$me, $sara] = $this->people();

        $this->actingAs($me)->post('/posts', ['body' => 'يلا يا @sara_x نتقابل']);

        $post = Post::firstOrFail();

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('class="mention"', false)
            ->assertSee(route('profile.show', $sara), false);
    }

    public function test_a_name_that_belongs_to_nobody_stays_plain_text(): void
    {
        [$me] = $this->people();

        $this->actingAs($me)->post('/posts', ['body' => 'كلمني على @no_such_person']);

        $post = Post::firstOrFail();

        $this->actingAs($me)->get(route('posts.show', $post))
            ->assertOk()
            ->assertDontSee('class="mention"', false)
            ->assertSee('@no_such_person');
    }

    public function test_naming_yourself_rings_nothing(): void
    {
        [$me] = $this->people();

        $this->actingAs($me)->post('/posts', ['body' => 'أنا @mohamed وبرحب بنفسي']);

        $this->assertSame(0, $me->fresh()->notifications()->count());
    }

    public function test_the_same_name_twice_is_one_bell(): void
    {
        [$me, $sara] = $this->people();

        $this->actingAs($me)->post('/posts', ['body' => '@sara_x و @sara_x تاني']);

        $this->assertSame(1, $sara->fresh()->notifications()->count());
    }

    public function test_a_comment_that_names_someone_rings_their_bell(): void
    {
        [$me, $sara] = $this->people();
        $third = User::factory()->create(['username' => 'ahmed_ali']);
        $post = Post::create(['user_id' => $third->id, 'body' => 'بوست عادي']);

        $this->actingAs($me)->post(route('posts.comments.store', $post), ['body' => 'رأي @sara_x إيه؟'])
            ->assertRedirect();

        $this->assertSame(1, $sara->fresh()->notifications()->count());
    }

    public function test_the_post_owner_does_not_get_a_second_bell_for_the_same_comment(): void
    {
        [$me, $sara] = $this->people();
        $post = Post::create(['user_id' => $sara->id, 'body' => 'بوست سارة']);

        $this->actingAs($me)->post(route('posts.comments.store', $post), ['body' => '@sara_x شوفي ده'])
            ->assertRedirect();

        // One bell for the comment, not two.
        $this->assertSame(1, $sara->fresh()->notifications()->count());
    }

    public function test_uppercase_typing_still_finds_the_account(): void
    {
        [$me, $sara] = $this->people();

        $this->actingAs($me)->post('/posts', ['body' => 'يا @SARA_X']);

        $this->assertSame(1, $sara->fresh()->notifications()->count());
    }

    public function test_a_blocked_person_is_not_told(): void
    {
        [$me, $sara] = $this->people();
        $sara->blockedUsers()->attach($me->id);

        $this->actingAs($me)->post('/posts', ['body' => 'يا @sara_x']);

        $this->assertSame(0, $sara->fresh()->notifications()->count());
    }

    public function test_a_mention_in_a_private_group_does_not_reach_a_non_member(): void
    {
        [$me, $sara] = $this->people();
        $group = Group::create(['name' => 'قافلة', 'slug' => 'qafila', 'privacy' => 'private', 'owner_id' => $me->id]);
        $group->members()->attach($me->id, ['role' => 'owner']);

        $this->actingAs($me)->post(route('groups.posts.store', $group), ['body' => 'يا @sara_x']);

        $this->assertSame(0, $sara->fresh()->notifications()->count());
    }

    public function test_a_mention_in_a_public_group_reaches_the_person(): void
    {
        [$me, $sara] = $this->people();
        $group = Group::create(['name' => 'عام', 'slug' => 'aam', 'privacy' => 'public', 'owner_id' => $me->id]);
        $group->members()->attach($me->id, ['role' => 'owner']);

        $this->actingAs($me)->post(route('groups.posts.store', $group), ['body' => 'يا @sara_x']);

        $this->assertSame(1, $sara->fresh()->notifications()->count());
    }

    public function test_a_wall_of_names_is_capped(): void
    {
        [$me] = $this->people();
        $names = [];

        for ($i = 1; $i <= 12; $i++) {
            User::factory()->create(['username' => 'person_'.$i]);
            $names[] = '@person_'.$i;
        }

        $this->actingAs($me)->post('/posts', ['body' => implode(' ', $names)]);

        $notified = User::whereIn('username', array_map(fn ($n) => ltrim($n, '@'), $names))
            ->withCount('notifications')
            ->get()
            ->sum('notifications_count');

        $this->assertSame(10, $notified);
    }
}
