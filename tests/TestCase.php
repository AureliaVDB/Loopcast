<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages are tested without built CSS/JS (no `npm run build` needed in CI).
        $this->withoutVite();
    }
}
