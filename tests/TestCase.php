<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Skip a test that exercises a route intentionally commented out in routes/api.php.
     * The implementation stays built for a future step; remove the call when the route is enabled.
     */
    protected function skipDisabledEndpoint(): void
    {
        $this->markTestSkipped('Endpoint intentionally disabled for future use.');
    }
}
