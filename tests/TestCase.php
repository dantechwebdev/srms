<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests must not depend on a frontend build having been run;
        // Inertia page assertions don't need real Vite assets.
        $this->withoutVite();
    }
}
