<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** The feed is behind auth, so a guest is redirected to the login screen. */
    public function test_guest_is_redirected_from_the_feed(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
