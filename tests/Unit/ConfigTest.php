<?php

namespace Malipopay\Laravel\Tests\Unit;

use Malipopay\Laravel\MalipopayManager;
use Malipopay\Laravel\Tests\TestCase;
use Malipopay\Malipopay as MalipopayClient;

class ConfigTest extends TestCase
{
    public function test_client_is_registered_as_singleton(): void
    {
        $a = app('malipopay');
        $b = app('malipopay');

        $this->assertSame($a, $b);
        $this->assertInstanceOf(MalipopayClient::class, $a);
    }

    public function test_manager_is_registered(): void
    {
        $manager = app(MalipopayManager::class);

        $this->assertInstanceOf(MalipopayManager::class, $manager);
        $this->assertInstanceOf(MalipopayClient::class, $manager->client());
    }

    public function test_webhook_route_is_registered(): void
    {
        $this->assertTrue(\Route::has('malipopay.webhook'));
    }

    public function test_config_values_loaded(): void
    {
        $this->assertSame('test-key', config('malipopay.api_key'));
        $this->assertSame('uat', config('malipopay.environment'));
        $this->assertSame('whsec_test_secret', config('malipopay.webhook.secret'));
    }
}
