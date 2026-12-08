<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The page the stores ask for: anyone can read how to close an account. */
class AccountDeletionPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_how_to_delete_an_account(): void
    {
        $this->get('/delete-account')
            ->assertOk()
            ->assertSee('حذف الحساب')
            ->assertSee('support@wasal.app');
    }

    public function test_the_privacy_page_points_at_it(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee(route('account.deletion'));
    }
}
