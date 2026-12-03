<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    private static bool $isolatedDatabaseEnsured = false;

    /**
     * Create the application and isolate the local PostgreSQL testing database per worktree.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->isolateTestingDatabase($app);

        return $app;
    }

    private function isolateTestingDatabase(Application $app): void
    {
        if (! $app->environment('testing')) {
            return;
        }

        if (config('database.default') !== 'pgsql') {
            return;
        }

        if (config('database.connections.pgsql.database') !== 'courses_testing') {
            return;
        }

        $isolatedDatabase = 'courses_testing_'.substr(sha1($app->basePath()), 0, 8);

        if (! self::$isolatedDatabaseEnsured) {
            $exists = DB::connection('pgsql')->selectOne(
                'SELECT 1 FROM pg_database WHERE datname = ?',
                [$isolatedDatabase]
            );

            if ($exists === null) {
                DB::connection('pgsql')->statement("CREATE DATABASE \"{$isolatedDatabase}\"");
            }

            self::$isolatedDatabaseEnsured = true;
        }

        config()->set('database.connections.pgsql.database', $isolatedDatabase);
        DB::purge('pgsql');
    }
}
