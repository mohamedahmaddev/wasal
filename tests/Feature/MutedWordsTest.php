<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\MutedWord;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The words a person never wants to see again, on the website and in the app. */
class MutedWordsTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function follow(User $me, User $friend): void
    {
        $me->following()->attach($friend->id);
        $friend->following()->attach($me->id);
    }

    public function test_a_hidden_word_keeps_its_posts_out_of_the_feed_and_explore(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $this->follow($me, $friend);

        Post::create(['user_id' => $friend->id, 'body' => 'ماتش كورة وفيلم النهاردة']);
        Post::create(['user_id' => $friend->id, 'body' => 'قهوة الصبح']);

        $h = $this->headers($me);
        $this->withHeaders($h)->postJson('/api/v1/muted-words', ['word' => 'فيلم'])->assertCreated();

        $feed = $this->withHeaders($h)->getJson('/api/v1/feed')->assertOk()->json('data');
        $this->assertCount(1, $feed);
        $this->assertSame('قهوة الصبح', $feed[0]['body']);

        $explore = $this->withHeaders($h)->getJson('/api/v1/explore')->assertOk()->json('data');
        $this->assertCount(1, $explore);
        $this->assertSame('قهوة الصبح', $explore[0]['body']);
    }

    public function test_the_match_ignores_case_and_a_repost_is_judged_by_what_it_carries(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();
        $other = User::factory()->create();
        $this->follow($me, $friend);
        $this->follow($me, $other);

        $original = Post::create(['user_id' => $friend->id, 'body' => 'Film night at eight']);
        Post::create(['user_id' => $other->id, 'body' => '', 'repost_of_id' => $original->id]);

        $h = $this->headers($me);
        // Stored folded, so the word is matched however it was typed.
        $this->withHeaders($h)->postJson('/api/v1/muted-words', ['word' => 'FILM'])->assertCreated();
        $this->assertDatabaseHas('muted_words', ['user_id' => $me->id, 'word' => 'film']);

        $this->assertCount(0, $this->withHeaders($h)->getJson('/api/v1/feed')->assertOk()->json('data'));
    }

    public function test_the_settings_page_adds_and_removes_a_word(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->post(route('settings.mutedWords.store'), ['word' => 'سياسة'])
            ->assertRedirect();
        $this->assertDatabaseHas('muted_words', ['user_id' => $me->id, 'word' => 'سياسة']);

        $this->actingAs($me)->get(route('settings.index'))->assertOk()->assertSee('سياسة');

        $word = MutedWord::firstOrFail();
        $this->actingAs($me)->delete(route('settings.mutedWords.destroy', $word))->assertRedirect();
        $this->assertSame(0, MutedWord::count());
    }

    public function test_a_word_belongs_to_one_person_and_the_list_has_a_ceiling(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->withHeaders($this->headers($me))->postJson('/api/v1/muted-words', ['word' => 'كورة'])->assertCreated();
        // The same word twice is harmless, not a second row.
        $this->withHeaders($this->headers($me))->postJson('/api/v1/muted-words', ['word' => ' كورة '])->assertCreated();
        $this->assertSame(1, MutedWord::count());

        // Nobody else's list holds it.
        $this->withHeaders($this->headers($other))->getJson('/api/v1/muted-words')->assertOk()->assertJsonCount(0, 'data');

        for ($i = 1; $i < MutedWord::MAX_WORDS; $i++) {
            MutedWord::create(['user_id' => $me->id, 'word' => 'كلمة'.$i]);
        }

        $this->withHeaders($this->headers($me))->postJson('/api/v1/muted-words', ['word' => 'واحدة زيادة'])->assertStatus(422);
    }

    public function test_a_word_with_pattern_characters_is_refused(): void
    {
        $me = User::factory()->create();

        foreach (['%', 'كل%', 'a_b'] as $bad) {
            $this->withHeaders($this->headers($me))->postJson('/api/v1/muted-words', ['word' => $bad])->assertStatus(422);
        }

        $this->assertSame(0, MutedWord::count());
    }

    public function test_only_the_owner_can_remove_a_word(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $word = MutedWord::create(['user_id' => $me->id, 'word' => 'كورة']);

        $this->withHeaders($this->headers($other))->deleteJson('/api/v1/muted-words/'.$word->id)->assertForbidden();
        $this->assertSame(1, MutedWord::count());

        $this->withHeaders($this->headers($me))->deleteJson('/api/v1/muted-words/'.$word->id)->assertOk();
        $this->assertSame(0, MutedWord::count());
    }

    public function test_a_stranger_cannot_read_or_write_the_list(): void
    {
        $this->getJson('/api/v1/muted-words')->assertUnauthorized();
        $this->postJson('/api/v1/muted-words', ['word' => 'كورة'])->assertUnauthorized();
        $this->get(route('settings.index'))->assertRedirect(route('login'));
    }
}
