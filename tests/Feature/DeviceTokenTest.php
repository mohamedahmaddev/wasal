<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The app tells the server which phone to push to, and can take it back. */
class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    private function bearer(User $user): array
    {
        [, $plain] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_a_phone_registers_its_push_token(): void
    {
        $user = User::factory()->create(['username' => 'push_me']);

        $this->postJson('/api/v1/devices', ['token' => 'tok-abc', 'platform' => 'android'], $this->bearer($user))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $row = DeviceToken::firstWhere('token', 'tok-abc');
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame('android', $row->platform);
        $this->assertNotNull($row->last_seen_at);
    }

    public function test_registering_the_same_phone_again_does_not_make_a_second_row(): void
    {
        $user = User::factory()->create(['username' => 'push_twice']);

        $this->postJson('/api/v1/devices', ['token' => 'tok-same'], $this->bearer($user))->assertOk();
        $this->postJson('/api/v1/devices', ['token' => 'tok-same'], $this->bearer($user))->assertOk();

        $this->assertSame(1, DeviceToken::where('token', 'tok-same')->count());
    }

    public function test_signing_in_on_the_same_phone_moves_the_token_to_the_new_account(): void
    {
        $first = User::factory()->create(['username' => 'push_first']);
        $second = User::factory()->create(['username' => 'push_second']);

        $this->postJson('/api/v1/devices', ['token' => 'tok-move'], $this->bearer($first))->assertOk();
        $this->postJson('/api/v1/devices', ['token' => 'tok-move'], $this->bearer($second))->assertOk();

        $this->assertSame($second->id, DeviceToken::firstWhere('token', 'tok-move')->user_id);
    }

    public function test_a_phone_can_stop_its_notifications(): void
    {
        $user = User::factory()->create(['username' => 'push_stop']);
        $this->postJson('/api/v1/devices', ['token' => 'tok-stop'], $this->bearer($user))->assertOk();

        $this->deleteJson('/api/v1/devices', ['token' => 'tok-stop'], $this->bearer($user))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(0, DeviceToken::count());
    }

    public function test_another_account_cannot_unregister_a_phone_it_does_not_own(): void
    {
        $owner = User::factory()->create(['username' => 'push_owner']);
        $other = User::factory()->create(['username' => 'push_other']);
        $this->postJson('/api/v1/devices', ['token' => 'tok-mine'], $this->bearer($owner))->assertOk();

        $this->deleteJson('/api/v1/devices', ['token' => 'tok-mine'], $this->bearer($other))->assertOk();

        $this->assertSame(1, DeviceToken::where('token', 'tok-mine')->count());
    }

    public function test_a_token_is_required(): void
    {
        $user = User::factory()->create(['username' => 'push_empty']);

        $this->postJson('/api/v1/devices', [], $this->bearer($user))
            ->assertStatus(422)
            ->assertJsonValidationErrors('token');
    }
}
