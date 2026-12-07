<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Search only works when you know a name. The people directory is the other
 * half: a list of everyone, on the web and in the app.
 */
class PeopleDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_web_page_lists_other_people_but_not_me(): void
    {
        $me = User::factory()->create(['name' => 'Me Myself']);
        $other = User::factory()->create(['name' => 'Other Person']);

        $res = $this->actingAs($me)->get('/people')->assertOk();
        $names = collect($res->viewData('people')->items())->pluck('username')->all();

        $this->assertContains($other->username, $names);
        $this->assertNotContains($me->username, $names);
    }

    public function test_the_web_page_hides_blocked_people_and_honours_the_search(): void
    {
        $me = User::factory()->create();
        $hidden = User::factory()->create(['name' => 'Hidden Person']);
        $wanted = User::factory()->create(['name' => 'Wanted Person']);

        $me->blockedUsers()->attach($hidden->id);

        $all = collect($this->actingAs($me)->get('/people')->assertOk()->viewData('people')->items())->pluck('username')->all();
        $this->assertNotContains($hidden->username, $all);
        $this->assertContains($wanted->username, $all);

        $filtered = collect($this->actingAs($me)->get('/people?q=Wanted')->assertOk()->viewData('people')->items())->pluck('username')->all();
        $this->assertContains($wanted->username, $filtered);
        $this->assertNotContains($hidden->username, $filtered);
    }

    public function test_the_sidebar_and_the_search_page_link_to_the_directory(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/')->assertOk()->assertSee(route('people'), false);
        $this->actingAs($me)->get('/search')->assertOk()->assertSee(route('people'), false);
    }

    public function test_the_api_directory_leaves_out_me_and_blocked_people(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create(['name' => 'Friend Person']);
        $enemy = User::factory()->create(['name' => 'Enemy Person']);
        [, $plain] = ApiToken::issue($me);

        $me->blockedUsers()->attach($enemy->id);

        $res = $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/people')
            ->assertOk()
            ->json();

        $names = array_column($res['users'], 'username');
        $this->assertContains($friend->username, $names);
        $this->assertNotContains($enemy->username, $names);
        $this->assertNotContains($me->username, $names);
    }

    public function test_the_api_directory_search_filters_by_name(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['name' => 'Karim One']);
        User::factory()->create(['name' => 'Someone Else']);
        [, $plain] = ApiToken::issue($me);

        $res = $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/people?q=Karim')
            ->assertOk()
            ->json();

        $this->assertCount(1, $res['users']);
        $this->assertSame('Karim One', $res['users'][0]['name']);
    }
}
