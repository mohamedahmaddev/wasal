<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The global throttle is shared between runs through the cache, which
        // made a full suite run fail now and then on an unrelated test. The
        // rate limits themselves are not what these tests are about.
        $this->withoutMiddleware(ThrottleRequests::class);
    }
}
