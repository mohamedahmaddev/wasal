<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Search ignores the shape of the letters: case, and how Arabic is written. */
class SearchCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_name_is_found_whatever_case_it_is_typed_in(): void
    {
        $me = User::factory()->create();
        $person = User::factory()->create(['name' => 'Mohamed Ali', 'username' => 'mohamed_ali']);
        Group::create(['name' => 'Cairo Runners', 'slug' => 'cairo-runners', 'privacy' => 'public', 'owner_id' => $person->id]);

        $this->actingAs($me)->get('/people?q=mohamed')->assertOk()->assertSee('Mohamed Ali');
        $this->actingAs($me)->get('/search?q=cairo')->assertOk()->assertSee('Cairo Runners');
    }

    public function test_an_arabic_name_is_found_in_any_of_its_shapes(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['name' => 'أحمد مصطفى', 'username' => 'ahmed_m']);

        // The same name without the hamza and with a dotless yaa.
        $this->actingAs($me)->get('/people?q=احمد مصطفي')->assertOk()->assertSee('أحمد مصطفى');
    }
}
