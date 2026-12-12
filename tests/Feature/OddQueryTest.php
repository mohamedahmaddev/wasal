<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A wrong value in the address bar is a wrong link, not a server fault. These
 * are the pages a signed-in person opens with the keyboard rather than a link:
 * a page number typed by hand, a sort that no longer exists, a stray quote.
 */
class OddQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_signed_in_pages_survive_odd_query_strings(): void
    {
        $me = User::factory()->create(['username' => 'odd_me']);
        $other = User::factory()->create(['username' => 'odd_other']);
        $me->following()->attach($other->id);
        Post::create(['user_id' => $other->id, 'body' => 'بوست للتجربة']);
        Group::create(['name' => 'جروب', 'slug' => 'odd-group', 'privacy' => 'public', 'owner_id' => $me->id]);
        Page::create(['name' => 'صفحة', 'slug' => 'odd-page', 'category' => 'business', 'owner_id' => $me->id]);

        $odd = ['page=abc', 'page=-1', 'page=999999', 'sort=bogus', 'type=bogus', "q=%27", 'tab=bogus', 'before=abc', 'after=abc'];

        $paths = [
            '/', '/people', '/settings', '/saved', '/mentions', '/notifications', '/archive',
            '/stories/archive', '/follow-requests', '/groups', '/pages', '/events', '/explore',
            '/search', '/@odd_me', '/@odd_other/followers', '/@odd_other/following',
            '/groups/odd-group', '/pages/odd-page', '/hashtags',
        ];

        $faults = [];

        foreach ($paths as $path) {
            foreach ($odd as $query) {
                $status = $this->actingAs($me)->get($path.'?'.$query)->getStatusCode();

                if ($status >= 500) {
                    $faults[] = $path.'?'.$query.' => '.$status;
                }
            }
        }

        $this->assertSame([], $faults, 'a server fault on an odd link: '.implode(', ', $faults));
    }
}
