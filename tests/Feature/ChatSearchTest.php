<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Searching inside one conversation, on the website and in the app. */
class ChatSearchTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: User, 2: User} */
    private function people(): array
    {
        return [
            User::factory()->create(['message_privacy' => 'everyone']),
            User::factory()->create(['message_privacy' => 'everyone']),
            User::factory()->create(['message_privacy' => 'everyone']),
        ];
    }

    private function say(User $from, User $to, string $body): Message
    {
        return Message::create(['sender_id' => $from->id, 'receiver_id' => $to->id, 'body' => $body]);
    }

    private function headers(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_website_finds_only_matching_messages_in_this_conversation(): void
    {
        [$me, $partner, $stranger] = $this->people();

        $this->say($me, $partner, 'فاضل يومين على السفر');
        $this->say($partner, $me, 'السفر يوم الخميس الصبح');
        $this->say($me, $partner, 'حاجة تانية خالص');
        $this->say($me, $stranger, 'السفر مع حد تاني');

        $res = $this->actingAs($me)
            ->getJson('/chat/@'.$partner->username.'/search?q='.urlencode('السفر'))
            ->assertOk();

        $bodies = collect($res->json('results'))->pluck('body')->all();

        $this->assertCount(2, $bodies);
        $this->assertTrue(collect($bodies)->contains(fn ($body) => str_contains($body, 'الخميس')));
        $this->assertFalse(collect($bodies)->contains(fn ($body) => str_contains($body, 'حد تاني')));
    }

    public function test_a_one_letter_search_returns_nothing_instead_of_everything(): void
    {
        [$me, $partner] = $this->people();
        $this->say($me, $partner, 'أهلا');

        $this->actingAs($me)
            ->getJson('/chat/@'.$partner->username.'/search?q=a')
            ->assertOk()
            ->assertJsonCount(0, 'results');
    }

    public function test_a_wildcard_never_matches_the_whole_conversation(): void
    {
        [$me, $partner] = $this->people();
        $this->say($me, $partner, 'الخصم 50% النهاردة');
        $this->say($me, $partner, 'كلام عادي');

        // % and _ are treated as plain characters, so they cannot be used as
        // wildcards to pull back every message in the chat.
        $this->actingAs($me)
            ->getJson('/chat/@'.$partner->username.'/search?q='.urlencode('%'))
            ->assertOk()
            ->assertJsonCount(0, 'results');
    }

    public function test_the_chat_page_offers_the_search_box(): void
    {
        [$me, $partner] = $this->people();

        $this->actingAs($me)->get('/chat/@'.$partner->username)
            ->assertOk()
            ->assertSee('id="search-btn"', false)
            ->assertSee('id="search-input"', false);
    }

    public function test_the_app_searches_the_same_conversation(): void
    {
        [$me, $partner, $stranger] = $this->people();

        $this->say($partner, $me, 'الميعاد الساعة سبعة');
        $this->say($me, $stranger, 'الميعاد مع حد تاني');

        $res = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/chats/'.$partner->username.'/search?q='.urlencode('الميعاد'))
            ->assertOk();

        $rows = $res->json('data');
        $this->assertCount(1, $rows);
        $this->assertFalse($rows[0]['mine']);
        $this->assertStringContainsString('سبعة', $rows[0]['body']);
    }

    public function test_the_app_needs_a_real_conversation_or_permission(): void
    {
        $me = User::factory()->create(['message_privacy' => 'nobody']);
        $stranger = User::factory()->create(['message_privacy' => 'nobody']);

        $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/chats/'.$stranger->username.'/search?q='.urlencode('أي حاجة'))
            ->assertForbidden();
    }
}
