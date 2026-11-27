<?php

namespace Tests;

use App\Support\ProductionHardening;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Os testes não dependem do build do Vite (public/build).
        $this->withoutVite();

        ProductionHardening::flushWarnings();
    }
}
