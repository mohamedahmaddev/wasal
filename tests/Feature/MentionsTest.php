<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The @ list in the composer asks the API who to suggest. It used to answer 500
 * on anything but Postgres, so the app's mention list was simply broken.
 */
class MentionsTest extends TestCase
{
    use RefreshDatabase;

    private function auth(User $me): array
    {
        [, $token] = ApiToken::issue($me);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_it_suggests_a_person_whose_name_was_typed_without_a_hamza(): void
    {
        $me = User::factory()->create();
        $ahmed = User::factory()->create(['name' => 'أحمد سعيد', 'username' => 'ahmed_saeed']);

        $res = $this->withHeaders($this->auth($me))
            ->getJson('/api/v1/mentions?q='.urlencode('احمد'))
            ->assertOk();

        $this->assertSame($ahmed->username, $res->json('data.0.username'));
    }

    public function test_it_finds_a_username_and_leaves_me_out(): void
    {
        $me = User::factory()->create(['name' => 'محمود', 'username' => 'mahmoud_x']);
        $other = User::factory()->create(['name' => 'مريم', 'username' => 'maryam_x']);

        $res = $this->withHeaders($this->auth($me))
            ->getJson('/api/v1/mentions?q=m')
            ->assertOk();

        $names = collect($res->json('data'))->pluck('username')->all();
        $this->assertContains($other->username, $names);
        $this->assertNotContains($me->username, $names);
    }

    public function test_an_empty_query_still_answers(): void
    {
        $me = User::factory()->create();
        User::factory()->count(3)->create();

        $this->withHeaders($this->auth($me))->getJson('/api/v1/mentions')->assertOk()->assertJsonCount(3, 'data');
    }
}
