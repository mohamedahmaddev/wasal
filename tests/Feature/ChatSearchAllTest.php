<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One search box for the whole inbox: the words are looked for in every
 * conversation, not only the one that happens to be open.
 */
class ChatSearchAllTest extends TestCase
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

    public function test_the_website_finds_a_message_in_any_conversation(): void
    {
        [$me, $partner, $other] = $this->people();

        $this->say($partner, $me, 'الحجز يوم الخميس الساعة سبعة');
        $this->say($me, $other, 'الخميس مش مناسب، خليه الجمعة');
        $this->say($me, $partner, 'تمام يا صاحبي');

        $res = $this->actingAs($me)->get('/chat/search?q='.urlencode('الخميس'))->assertOk();

        $res->assertSee('الحجز يوم', false);
        $res->assertSee('الساعة سبعة', false);
        $res->assertSee('خليه الجمعة', false);
        $res->assertDontSee('تمام يا صاحبي', false);
    }

    public function test_a_stranger_s_messages_never_show_up(): void
    {
        [$me, $partner, $stranger] = $this->people();
        $outsider = User::factory()->create(['message_privacy' => 'everyone']);

        $this->say($partner, $me, 'الاجتماع الساعة تسعة');
        // Two other people talking to each other about the same word.
        $this->say($stranger, $outsider, 'الاجتماع بتاعهم الساعة عشرة');

        $this->actingAs($me)->get('/chat/search?q='.urlencode('الاجتماع'))
            ->assertOk()
            ->assertSee('الساعة تسعة', false)
            ->assertDontSee('الساعة عشرة', false);
    }

    public function test_the_arabic_letters_are_matched_in_one_shape(): void
    {
        [$me, $partner] = $this->people();
        $this->say($partner, $me, 'ساره جابت الحاجة');

        // Written the other way round, the way people type it.
        $this->actingAs($me)->get('/chat/search?q='.urlencode('سارة'))
            ->assertOk()
            ->assertSee('ساره جابت الحاجة', false);
    }

    public function test_a_message_deleted_for_me_is_gone_from_my_search(): void
    {
        [$me, $partner] = $this->people();

        $kept = $this->say($partner, $me, 'العنوان الجديد شارع الجمهورية');
        $mine = $this->say($me, $partner, 'العنوان القديم شارع الجيش');

        // Deleting for me only hides my side of the conversation.
        $mine->forceFill(['hidden_for_sender' => true])->save();

        $this->actingAs($me)->get('/chat/search?q='.urlencode('العنوان'))
            ->assertOk()
            ->assertSee('شارع الجمهورية', false)
            ->assertDontSee('شارع الجيش', false);
    }

    public function test_a_message_deleted_for_everyone_is_not_found(): void
    {
        [$me, $partner] = $this->people();

        $gone = $this->say($partner, $me, 'الكود السري 4321');
        $gone->forceFill(['deleted_at' => now()])->save();

        $this->actingAs($me)->get('/chat/search?q='.urlencode('الكود'))
            ->assertOk()
            ->assertDontSee('4321', false);
    }

    public function test_a_blocked_person_is_left_out(): void
    {
        [$me, $partner] = $this->people();

        $this->say($partner, $me, 'كلام من حد أنا عامله بلوك');

        DB::table('blocks')->insert([
            'blocker_id' => $me->id,
            'blocked_id' => $partner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($me)->get('/chat/search?q='.urlencode('كلام'))
            ->assertOk()
            ->assertDontSee('عامله بلوك', false);
    }

    public function test_a_one_letter_search_says_what_to_do_instead_of_listing_everything(): void
    {
        [$me, $partner] = $this->people();
        $this->say($partner, $me, 'أهلا بيك');

        $this->actingAs($me)->get('/chat/search?q=a')
            ->assertOk()
            ->assertSee('اكتب حرفين على الأقل', false)
            ->assertDontSee('أهلا بيك', false);
    }

    public function test_the_message_list_points_at_the_search(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get(route('chat.index'))
            ->assertOk()
            ->assertSee(route('chat.searchAll'), false);
    }

    public function test_the_app_gets_the_same_results_grouped_by_person(): void
    {
        [$me, $partner, $other] = $this->people();

        $this->say($partner, $me, 'المعاد الأخير بكرة');
        $this->say($me, $partner, 'المعاد اتأجل');
        $this->say($me, $other, 'المعاد بتاع الشغل');

        $res = $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/chats/search?q='.urlencode('المعاد'))
            ->assertOk();

        $groups = $res->json('data');
        $this->assertCount(2, $groups);

        $byHandle = collect($groups)->keyBy(fn ($group) => $group['partner']['username']);

        $this->assertSame(2, $byHandle[$partner->username]['count']);
        $this->assertSame(1, $byHandle[$other->username]['count']);
        $this->assertCount(2, $byHandle[$partner->username]['messages']);
        $this->assertTrue(collect($byHandle[$partner->username]['messages'])->contains(fn ($row) => $row['mine'] === true));
    }

    public function test_the_app_search_needs_two_letters_too(): void
    {
        [$me, $partner] = $this->people();
        $this->say($partner, $me, 'أهلا');

        $this->withHeaders($this->headers($me))
            ->getJson('/api/v1/chats/search?q=a')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
