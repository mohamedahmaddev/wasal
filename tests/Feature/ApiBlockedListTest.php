<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiBlockedListTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_the_people_i_blocked_and_nobody_else(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create(['name' => 'محظور']);
        $fine = User::factory()->create(['name' => 'عادي']);

        $me->blockedUsers()->attach($blocked->id);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me/blocked')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'محظور')
            ->assertJsonPath('data.0.username', $blocked->username);
    }

    public function test_unblocking_takes_them_off_the_list(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        $me->blockedUsers()->attach($blocked->id);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/v1/users/{$blocked->username}/block")
            ->assertOk()
            ->assertJsonPath('blocked', false);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me/blocked')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_guest_cannot_read_the_list(): void
    {
        $this->getJson('/api/v1/me/blocked')->assertUnauthorized();
    }
}
