<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes tidak memerlukan hasil build Vite (npm run build).
        $this->withoutVite();

        // Hasil tes tidak bergantung pada APP_LOCALE di .env.
        app()->setLocale('id');
        Carbon::setLocale('id');
    }
}
