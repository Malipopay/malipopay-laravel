<?php

namespace Malipopay\Laravel\Tests;

use Malipopay\Laravel\MalipopayServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [MalipopayServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Malipopay' => \Malipopay\Laravel\Facades\Malipopay::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('malipopay.api_key', 'test-key');
        $app['config']->set('malipopay.environment', 'uat');
        $app['config']->set('malipopay.webhook.secret', 'whsec_test_secret');

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
