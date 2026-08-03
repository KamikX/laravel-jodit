<?php

namespace Nasirkhan\LaravelJodit\Tests;

use Nasirkhan\LaravelJodit\JoditServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [JoditServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
        ]);
        // Existing connector tests exercise the documented legacy protocol.
        // Strict storage-scope behavior is covered by dedicated tests.
        $app['config']->set('jodit.require_storage_scope', false);
    }

    protected function defineDatabaseMigrationsAfterDatabaseRefreshed(): void
    {
        $this->loadLaravelMigrations();
    }
}
