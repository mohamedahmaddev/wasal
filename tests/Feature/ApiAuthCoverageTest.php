<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A new endpoint must not ship open by accident. Every /api/v1 route needs the
 * bearer guard unless it is one of the few that exist for people without an
 * account yet, and that list is short and named here on purpose.
 */
class ApiAuthCoverageTest extends TestCase
{
    /** The only v1 routes a signed-out app may call. */
    private const PUBLIC = [
        'api/v1/auth/challenge',
        'api/v1/auth/login',
        'api/v1/auth/register',
        'api/v1/auth/password-request',
        // Trades a short-lived challenge from a 2FA login for the token, so the
        // person has no token yet: the challenge is the only thing it accepts.
        'api/v1/auth/two-factor',
    ];

    public function test_every_v1_route_but_the_named_few_needs_a_token(): void
    {
        $open = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            if (in_array($uri, self::PUBLIC, true)) {
                continue;
            }

            if (! in_array('api.token', $route->gatherMiddleware(), true)) {
                $open[] = $uri;
            }
        }

        $this->assertSame([], $open, 'These v1 routes answer without a token: '.implode(', ', $open));
    }

    public function test_the_session_api_also_needs_a_signed_in_person(): void
    {
        $open = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/') || str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            if (! in_array('auth', $route->gatherMiddleware(), true)) {
                $open[] = $uri;
            }
        }

        $this->assertSame([], $open, 'These session routes answer signed out: '.implode(', ', $open));
    }
}
