<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Guardia de seguridad: la suite usa RefreshDatabase (migrate:fresh), así que
     * nunca debe poder apuntar a la base de datos de desarrollo.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'pgsql' || ! str_ends_with($database, '_test')) {
            $this->fail(
                "Los tests requieren PostgreSQL y una base de datos *_test (actual: {$connection}/{$database})."
            );
        }
    }
}
