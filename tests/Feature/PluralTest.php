<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use App\Support\Plural;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Counting words, in both languages. A single trans_choice string cannot hold
 * Arabic's six forms and English's two at once: English readers were shown
 * "no votes" for five votes, and Arabic said "3 عضو" instead of "3 أعضاء".
 */
class PluralTest extends TestCase
{
    use RefreshDatabase;

    public function test_arabic_uses_the_form_the_language_asks_for(): void
    {
        app()->setLocale('ar');

        $this->assertSame('مفيش أعضاء', Plural::members(0));
        $this->assertSame('عضو واحد', Plural::members(1));
        $this->assertSame('عضوين', Plural::members(2));
        $this->assertSame('3 أعضاء', Plural::members(3));
        $this->assertSame('10 أعضاء', Plural::members(10));
        $this->assertSame('15 عضو', Plural::members(15));

        $this->assertSame('مفيش أصوات', Plural::votes(0));
        $this->assertSame('صوت واحد', Plural::votes(1));
        $this->assertSame('صوتين', Plural::votes(2));
        $this->assertSame('7 أصوات', Plural::votes(7));
        $this->assertSame('40 صوت', Plural::votes(40));
    }

    public function test_english_says_it_the_english_way(): void
    {
        app()->setLocale('en');

        $this->assertSame('no members', Plural::members(0));
        $this->assertSame('one member', Plural::members(1));
        $this->assertSame('two members', Plural::members(2));
        $this->assertSame('5 members', Plural::members(5));

        $this->assertSame('no votes', Plural::votes(0));
        $this->assertSame('one vote', Plural::votes(1));
        $this->assertSame('5 votes', Plural::votes(5));
    }

    public function test_the_groups_page_shows_the_count_in_the_reader_language(): void
    {
        $owner = User::factory()->create();
        $group = Group::create(['name' => 'جروب', 'slug' => 'grp', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);
        foreach (User::factory()->count(2)->create() as $member) {
            $group->members()->attach($member->id, ['role' => 'member']);
        }

        $this->actingAs($owner)->withSession(['locale' => 'ar'])->get('/groups')->assertOk()->assertSee('3 أعضاء');

        $this->actingAs($owner)->withSession(['locale' => 'en'])->get('/groups')->assertOk()->assertSee('3 members');
    }
}
