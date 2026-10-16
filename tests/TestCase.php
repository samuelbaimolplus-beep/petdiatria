<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connectionName = $app['config']->get('database.default');
        $connection = $app['config']->get("database.connections.{$connectionName}", []);

        $isSafeTestDatabase = $app->environment('testing')
            && $connectionName === 'pgsql'
            && ($connection['driver'] ?? null) === 'pgsql'
            && ($connection['host'] ?? null) === '127.0.0.1'
            && (string) ($connection['port'] ?? '') === '5432'
            && ($connection['database'] ?? null) === 'petdiatria_pg_test_clean'
            && empty($connection['url']);

        if (! $isSafeTestDatabase) {
            throw new LogicException('Tests require the isolated local PostgreSQL test database.');
        }

        if ($app['config']->get('mail.default') !== 'array'
            || ($app['config']->get('mail.mailers.array.transport') !== 'array')) {
            throw new LogicException('Tests require the non-delivering array mailer.');
        }

        if ($app['config']->get('cache.limiter') !== 'array') {
            throw new LogicException('Tests require the isolated array rate limiter.');
        }

        return $app;
    }
}
