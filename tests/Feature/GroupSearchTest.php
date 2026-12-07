<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupSearchTest extends TestCase
{
    use RefreshDatabase;

    private function group(User $owner): Group
    {
        $group = Group::create(['name' => 'نادي الكتاب', 'slug' => 'books', 'privacy' => 'public', 'owner_id' => $owner->id]);
        $group->members()->attach($owner->id, ['role' => 'owner']);

        return $group;
    }

    public function test_the_website_searches_inside_a_group_wall(): void
    {
        $me = User::factory()->create();
        $group = $this->group($me);
        Post::create(['user_id' => $me->id, 'group_id' => $group->id, 'body' => 'كتاب النهاردة عن التاريخ']);
        Post::create(['user_id' => $me->id, 'group_id' => $group->id, 'body' => 'حد قرأ رواية جديدة؟']);

        $this->actingAs($me)->get(route('groups.show', $group))
            ->assertOk()
            ->assertSee('كتاب النهاردة عن التاريخ')
            ->assertSee('حد قرأ رواية جديدة؟');

        $this->actingAs($me)->get(route('groups.show', ['group' => $group, 'q' => 'روايه']))
            ->assertOk()
            ->assertSee('روايه'); // the search summary line
        $this->actingAs($me)->get(route('groups.show', ['group' => $group, 'q' => 'رواية']))
            ->assertOk()
            ->assertSee('حد قرأ رواية جديدة؟')
            ->assertDontSee('كتاب النهاردة عن التاريخ');

        $this->actingAs($me)->get(route('groups.show', ['group' => $group, 'q' => 'مفيش كلمة زي دي']))
            ->assertOk()
            ->assertSee('مفيش بوست في الجروب بالكلمة دي');
    }

    public function test_the_app_searches_inside_a_group_wall(): void
    {
        $me = User::factory()->create();
        $group = $this->group($me);
        Post::create(['user_id' => $me->id, 'group_id' => $group->id, 'body' => 'كتاب النهاردة عن التاريخ']);
        Post::create(['user_id' => $me->id, 'group_id' => $group->id, 'body' => 'حد قرأ رواية جديدة؟']);

        [, $plain] = ApiToken::issue($me);
        $headers = ['Authorization' => 'Bearer '.$plain];

        $all = $this->withHeaders($headers)->getJson('/api/v1/groups/books')->assertOk()->json('posts');
        $this->assertCount(2, $all);

        $found = $this->withHeaders($headers)->getJson('/api/v1/groups/books?q='.urlencode('رواية'))->assertOk()->json('posts');
        $this->assertCount(1, $found);
        $this->assertSame('حد قرأ رواية جديدة؟', $found[0]['body']);

        $none = $this->withHeaders($headers)->getJson('/api/v1/groups/books?q='.urlencode('مفيش كلمة زي دي'))->assertOk()->json('posts');
        $this->assertCount(0, $none);
    }
}
