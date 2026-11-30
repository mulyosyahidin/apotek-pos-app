<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTestDatabase();
    }

    /**
     * Tests use RefreshDatabase, which wipes the database. Refuse to run against
     * anything other than in-memory SQLite or a database named *_testing, so a
     * missing phpunit.xml override can never empty the development database.
     */
    private function ensureTestDatabase(): void
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        $isSafe = ($connection === 'sqlite' && $database === ':memory:')
            || str_ends_with($database, '_testing');

        if (! $isSafe) {
            throw new RuntimeException(
                "Test dihentikan: koneksi '{$connection}' ke database '{$database}' bukan database test. ".
                'Gunakan SQLite :memory: atau database berakhiran _testing.'
            );
        }
    }
}
