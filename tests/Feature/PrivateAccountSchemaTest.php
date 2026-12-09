<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The ground floor of private accounts: the flag and the request list. */
class PrivateAccountSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_account_is_public_until_it_says_otherwise(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->fresh()->is_private);
    }

    public function test_a_request_sits_between_the_two_people(): void
    {
        $owner = User::factory()->create(['is_private' => true]);
        $asker = User::factory()->create();

        $owner->followRequests()->attach($asker->id);

        $this->assertSame(1, $owner->followRequests()->count());
        $this->assertSame(1, $asker->sentFollowRequests()->count());
        $this->assertSame($owner->id, $asker->sentFollowRequests()->first()->id);
        // Asking is not following.
        $this->assertSame(0, $owner->followers()->count());
    }
}
