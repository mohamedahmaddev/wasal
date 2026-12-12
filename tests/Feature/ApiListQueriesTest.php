<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The database lives on another server, so a list screen costs what it costs
 * in round trips. A screenful of groups or pages must not add a query each.
 */
class ApiListQueriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_groups_list_does_not_run_queries_per_group(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();

        for ($i = 1; $i <= 20; $i++) {
            $group = Group::create([
                'name' => "جروب $i",
                'slug' => "group-$i",
                'privacy' => 'public',
                'owner_id' => $owner->id,
            ]);

            if ($i <= 3) {
                $group->members()->attach($me->id, ['role' => 'member']);
            }
        }

        [, $token] = ApiToken::issue($me);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/groups')
            ->assertOk()
            ->assertJsonCount(20, 'groups');

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Token, the two lists, their owners, the member counts, my places in
        // them, my pending requests and the admin switches. Never one per group.
        $this->assertLessThanOrEqual(12, $count, "20 groups took $count queries");
    }

    public function test_the_pages_list_does_not_run_queries_per_page(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();

        for ($i = 1; $i <= 12; $i++) {
            $page = Page::create([
                'name' => "صفحة $i",
                'slug' => "page-$i",
                'category' => 'business',
                'owner_id' => $owner->id,
            ]);

            if ($i <= 3) {
                $page->followers()->attach($me->id);
            }
        }

        [, $token] = ApiToken::issue($me);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/pages')
            ->assertOk()
            ->assertJsonCount(12, 'data');

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(12, $count, "12 pages took $count queries");
    }
}
