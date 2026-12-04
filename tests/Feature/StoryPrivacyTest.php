<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoryPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function story(User $author, string $audience = 'everyone', ?int $minutesAgo = null): Story
    {
        $media = Media::create([
            'user_id' => $author->id,
            'folder' => 'stories',
            'mime' => 'image/png',
            'byte_size' => 4,
            'data' => 'abcd',
        ]);

        $story = Story::create([
            'user_id' => $author->id,
            'image' => 'media:'.$media->id,
            'audience' => $audience,
        ]);

        if ($minutesAgo !== null) {
            $story->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();
        }

        return $story->fresh();
    }

    public function test_a_close_friends_story_is_not_for_a_plain_follower(): void
    {
        $author = User::factory()->create();
        $follower = User::factory()->create();
        $close = User::factory()->create();
        $author->followers()->attach([$follower->id, $close->id]);
        $author->closeFriends()->attach($close->id);

        $this->story($author, 'close');

        $this->actingAs($follower)->get('/stories/@'.$author->username)->assertForbidden();
        $this->actingAs($close)->get('/stories/@'.$author->username)->assertOk();
    }

    public function test_a_followers_story_stays_off_a_stranger(): void
    {
        $author = User::factory()->create();
        $follower = User::factory()->create();
        $stranger = User::factory()->create();
        $author->followers()->attach($follower->id);

        $this->story($author, 'followers');

        $this->actingAs($follower)->get('/stories/@'.$author->username)->assertOk();
        $this->actingAs($stranger)->get('/stories/@'.$author->username)->assertForbidden();
    }

    public function test_the_hide_list_beats_an_everyone_story(): void
    {
        $author = User::factory()->create();
        $person = User::factory()->create();
        $author->followers()->attach($person->id);
        $author->storyHidden()->attach($person->id);

        $this->story($author, 'everyone');

        $this->actingAs($person)->get('/stories/@'.$author->username)->assertForbidden();
    }

    public function test_a_block_hides_stories_both_ways(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();

        $this->story($author, 'everyone');

        $author->blockedUsers()->attach($other->id);
        $this->actingAs($other)->get('/stories/@'.$author->username)->assertForbidden();

        $author->blockedUsers()->detach($other->id);
        $other->blockedUsers()->attach($author->id);
        $this->actingAs($other)->get('/stories/@'.$author->username)->assertForbidden();
    }

    public function test_one_story_can_be_narrower_than_the_account_default(): void
    {
        $author = User::factory()->create(['story_privacy' => 'everyone']);
        $follower = User::factory()->create();
        $author->followers()->attach($follower->id);

        $this->story($author, 'close');

        $this->actingAs($follower)->get('/stories/@'.$author->username)->assertForbidden();
        $this->actingAs($author)->get('/stories/@'.$author->username)->assertOk();
    }

    public function test_the_owner_always_sees_their_own_story(): void
    {
        $author = User::factory()->create();
        $author->storyHidden()->attach(User::factory()->create()->id);

        $this->story($author, 'close');

        $this->actingAs($author)->get('/stories/@'.$author->username)->assertOk();
    }

    public function test_posting_a_story_keeps_the_chosen_audience(): void
    {
        $author = User::factory()->create(['story_privacy' => 'everyone']);

        $this->actingAs($author)
            ->post('/stories', ['body' => 'ستوري للمقربين', 'audience' => 'close'])
            ->assertRedirect();

        $this->assertSame('close', Story::first()->audience);
    }

    public function test_posting_without_a_choice_falls_back_to_the_account_default(): void
    {
        $author = User::factory()->create(['story_privacy' => 'followers']);

        $this->actingAs($author)->post('/stories', ['body' => 'بدون اختيار'])->assertRedirect();

        $this->assertSame('followers', Story::first()->audience);
    }

    public function test_an_unknown_audience_is_rejected(): void
    {
        $author = User::factory()->create();

        $this->actingAs($author)
            ->post('/stories', ['body' => 'x', 'audience' => 'everybody'])
            ->assertSessionHasErrors('audience');
    }

    public function test_a_close_story_photo_is_not_fetchable_by_a_plain_follower(): void
    {
        $author = User::factory()->create();
        $follower = User::factory()->create();
        $close = User::factory()->create();
        $author->followers()->attach([$follower->id, $close->id]);
        $author->closeFriends()->attach($close->id);

        $story = $this->story($author, 'close');
        $id = str_replace('media:', '', $story->image);

        $this->actingAs($follower)->get('/media/'.$id)->assertForbidden();
        $this->actingAs($close)->get('/media/'.$id)->assertOk();
        $this->actingAs($author)->get('/media/'.$id)->assertOk();
    }

    public function test_an_expired_story_photo_stops_being_fetchable(): void
    {
        $author = User::factory()->create();
        $follower = User::factory()->create();
        $author->followers()->attach($follower->id);

        $story = $this->story($author, 'everyone', minutesAgo: 60 * 25);
        $id = str_replace('media:', '', $story->image);

        $this->actingAs($follower)->get('/media/'.$id)->assertForbidden();
        $this->actingAs($author)->get('/media/'.$id)->assertOk();
    }

    public function test_the_settings_page_lists_followers_with_their_current_state(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create(['name' => 'صاحب قريب', 'username' => 'close_one']);
        $me->followers()->attach($friend->id);
        $me->closeFriends()->attach($friend->id);

        $this->actingAs($me)->get('/settings')
            ->assertOk()
            ->assertSee('مين يشوف ستورياتك')
            ->assertSee('صاحب قريب')
            ->assertSee('close_one');
    }

    public function test_the_close_friends_toggle_flips_both_ways(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $me->followers()->attach($friend->id);

        $this->actingAs($me)
            ->postJson('/settings/close-friends/'.$friend->id)
            ->assertOk()
            ->assertJson(['on' => true]);

        $this->assertTrue($me->closeFriends()->where('friend_id', $friend->id)->exists());

        $this->actingAs($me)
            ->postJson('/settings/close-friends/'.$friend->id)
            ->assertOk()
            ->assertJson(['on' => false]);

        $this->assertFalse($me->closeFriends()->where('friend_id', $friend->id)->exists());
    }

    public function test_the_hidden_toggle_flips_both_ways(): void
    {
        $me = User::factory()->create();
        $person = User::factory()->create();

        $this->actingAs($me)
            ->postJson('/settings/story-hidden/'.$person->id)
            ->assertOk()
            ->assertJson(['on' => true]);

        $this->assertTrue($me->storyHidden()->where('hidden_id', $person->id)->exists());

        $this->actingAs($me)
            ->postJson('/settings/story-hidden/'.$person->id)
            ->assertOk()
            ->assertJson(['on' => false]);

        $this->assertFalse($me->storyHidden()->where('hidden_id', $person->id)->exists());
    }

    public function test_you_cannot_put_yourself_on_either_list(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/settings/close-friends/'.$me->id)->assertStatus(422);
        $this->actingAs($me)->postJson('/settings/story-hidden/'.$me->id)->assertStatus(422);
    }

    public function test_the_settings_toggles_need_a_signed_in_person(): void
    {
        $other = User::factory()->create();

        $this->post('/settings/close-friends/'.$other->id)->assertRedirect('/login');
        $this->post('/settings/story-hidden/'.$other->id)->assertRedirect('/login');
    }
}
