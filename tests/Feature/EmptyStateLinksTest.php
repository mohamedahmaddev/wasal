<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An empty page should always have a next step. The chat list used to say
 * "start a conversation from someone's profile" and leave you to find one.
 */
class EmptyStateLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_chat_list_points_to_the_people_directory(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/chat')
            ->assertOk()
            ->assertSee(route('people'), false);
    }

    public function test_a_search_with_no_hits_does_not_pretend_the_list_is_empty(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/chat?q=zzzz')
            ->assertOk()
            ->assertSee(__('مفيش محادثة بالاسم ده.'))
            ->assertDontSee(__('شوف الناس'));
    }
}
