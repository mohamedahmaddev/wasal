<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Closing an account: the person and their own content go, the conversations
 * they were part of stay, and the row that is left says «حساب محذوف».
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_the_account_from_the_settings_page(): void
    {
        $me = User::factory()->create(['name' => 'مريم', 'username' => 'maryam', 'password' => 'secret-pass']);
        $friend = User::factory()->create();

        $post = Post::create(['user_id' => $me->id, 'body' => 'كلام هيتمسح']);
        $mine = Message::create(['sender_id' => $me->id, 'receiver_id' => $friend->id, 'body' => 'السلام عليكم', 'kind' => 'text']);

        $this->actingAs($me)
            ->post('/settings/delete-account', ['password' => 'secret-pass', 'confirm' => 'حذف'])
            ->assertRedirect('/');

        $this->assertGuest();

        $row = User::find($me->id);
        $this->assertNotNull($row->deleted_at);
        $this->assertSame('حساب محذوف', $row->name);
        $this->assertSame('deleted_'.$me->id, $row->username);
        $this->assertSame('deleted'.$me->id.'@wasal.invalid', $row->email);

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);

        // The conversation is the other person's too, so the message stays.
        $this->assertDatabaseHas('messages', ['id' => $mine->id]);
    }

    public function test_the_word_has_to_be_typed_to_close_the_account(): void
    {
        $me = User::factory()->create(['password' => 'secret-pass']);

        $this->actingAs($me)
            ->post('/settings/delete-account', ['password' => 'secret-pass', 'confirm' => 'لا'])
            ->assertSessionHasErrors('confirm');

        $this->assertNull(User::find($me->id)->deleted_at);
    }

    public function test_a_wrong_password_does_not_close_the_account(): void
    {
        $me = User::factory()->create(['password' => 'secret-pass']);

        $this->actingAs($me)
            ->post('/settings/delete-account', ['password' => 'wrong', 'confirm' => 'حذف'])
            ->assertSessionHasErrors('password');

        $this->assertNull(User::find($me->id)->deleted_at);
    }

    public function test_closing_the_account_from_the_app(): void
    {
        $me = User::factory()->create(['password' => 'secret-pass']);
        [, $token] = ApiToken::issue($me);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/v1/me', ['password' => 'secret-pass'])
            ->assertOk();

        $this->assertNotNull(User::find($me->id)->deleted_at);
        $this->assertSame(0, ApiToken::where('user_id', $me->id)->count());
    }
}
