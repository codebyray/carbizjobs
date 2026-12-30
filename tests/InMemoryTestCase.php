<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use RuntimeException;

// Schema rollbacks implicitly commit on MySQL. Keep those and synthetic loads disposable.
abstract class InMemoryTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'session.driver' => 'array',
            'mail.default' => 'array',
        ]);
        DB::setDefaultConnection('sqlite');

        if (DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('This test requires disposable in-memory SQLite.');
        }

        $this->artisan('migrate')->assertSuccessful();
    }
}
