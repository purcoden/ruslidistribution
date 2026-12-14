<?php

namespace Tests;

use App\Support\CompanyContext;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Vite assets aren't built during tests.
        $this->withoutVite();
        RoleCatalog::flush();
    }

    protected function context(): CompanyContext
    {
        return app(CompanyContext::class);
    }
}
