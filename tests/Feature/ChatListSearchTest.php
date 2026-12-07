<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatListSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_website_narrows_the_list_to_the_name_typed(): void
    {
        $me = User::factory()->create();
        $sara = User::factory()->create(['name' => 'سارة أحمد']);
        $marwan = User::factory()->create(['name' => 'مروان علي']);
        Message::create(['sender_id' => $sara->id, 'receiver_id' => $me->id, 'body' => 'هاي']);
        Message::create(['sender_id' => $marwan->id, 'receiver_id' => $me->id, 'body' => 'سلام']);

        $saraChat = route('chat.show', $sara);
        $marwanChat = route('chat.show', $marwan);

        $this->actingAs($me)->get(route('chat.index'))
            ->assertOk()
            ->assertSee($saraChat, false)
            ->assertSee($marwanChat, false);

        $this->actingAs($me)->get(route('chat.index', ['q' => 'سارة']))
            ->assertOk()
            ->assertSee($saraChat, false)
            ->assertDontSee($marwanChat, false);

        // The handle works too, and a name nobody has says so.
        $this->actingAs($me)->get(route('chat.index', ['q' => $marwan->username]))
            ->assertOk()
            ->assertSee($marwanChat, false)
            ->assertDontSee($saraChat, false);

        $this->actingAs($me)->get(route('chat.index', ['q' => 'حد مش موجود']))
            ->assertOk()
            ->assertSee('مفيش محادثة بالاسم ده');
    }
}
