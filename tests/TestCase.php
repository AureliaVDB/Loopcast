<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages are tested without built CSS/JS (no `npm run build` needed in CI).
        $this->withoutVite();

        // No test ever reaches the network (the real n8n, VIES, ...): an unfaked call fails the test.
        Http::preventStrayRequests();
    }
}
