<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A profile link whose handle is gone is a missing account, not a missing site.
 */
class MissingProfilePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unknown_handle_gets_the_missing_account_page(): void
    {
        $this->get('/@peopsujxh')
            ->assertNotFound()
            ->assertSee('الحساب مش موجود')
            ->assertSee('@peopsujxh');
    }

    public function test_the_missing_page_offers_a_way_back(): void
    {
        $response = $this->get('/@peopsujxh')->assertNotFound();

        $response->assertSee(route('feed'), false);
        $response->assertSee(route('explore'), false);
    }

    public function test_a_closed_account_reads_as_missing(): void
    {
        $user = User::factory()->create(['username' => 'gone_person']);
        $user->delete();

        $this->get('/@gone_person')
            ->assertNotFound()
            ->assertSee('الحساب مش موجود');
    }

    public function test_a_handle_that_exists_still_loads_the_profile(): void
    {
        $user = User::factory()->create(['username' => 'sara_ahmed']);

        $this->get('/@sara_ahmed')->assertOk()->assertSee($user->name);
    }

    public function test_the_page_is_case_insensitive(): void
    {
        $user = User::factory()->create(['username' => 'sara_ahmed']);

        $this->get('/@Sara_Ahmed')->assertOk()->assertSee($user->name);
    }
}
