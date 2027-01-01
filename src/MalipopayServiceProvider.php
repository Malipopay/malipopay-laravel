<?php

namespace Malipopay\Laravel;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Malipopay\Malipopay as MalipopayClient;
use Malipopay\Laravel\Console\Commands\InstallCommand;
use Malipopay\Laravel\Console\Commands\TestPaymentCommand;
use Malipopay\Laravel\Http\Controllers\CheckoutController;
use Malipopay\Laravel\Http\Controllers\WebhookController;

class MalipopayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/malipopay.php', 'malipopay');

        $this->app->singleton('malipopay', function ($app) {
            $config = $app['config']['malipopay'];

            return new MalipopayClient($config['api_key'], [
                'environment' => $config['environment'],
                'base_url' => $config['base_url'],
                'timeout' => isset($config['timeout']) ? (int) $config['timeout'] : null,
                'retries' => (int) $config['retries'],
                'webhook_secret' => $config['webhook']['secret'] ?? null,
            ]);
        });

        $this->app->alias('malipopay', MalipopayClient::class);

        $this->app->singleton(MalipopayManager::class, function ($app) {
            return new MalipopayManager($app['malipopay']);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/malipopay.php' => config_path('malipopay.php'),
            ], 'malipopay-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'malipopay-migrations');

            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

            $this->commands([
                InstallCommand::class,
                TestPaymentCommand::class,
            ]);
        }

        $this->registerRoutes();
        $this->registerBladeDirectives();
    }

    protected function registerRoutes(): void
    {
        if (! config('malipopay.routes.register', true)) {
            return;
        }

        Route::middleware(config('malipopay.routes.middleware', ['api']))
            ->post(config('malipopay.webhook.path', 'webhooks/malipopay'), [WebhookController::class, 'handle'])
            ->name('malipopay.webhook');

        Route::middleware([...config('malipopay.routes.middleware', ['api']), 'throttle:60,1'])
            ->post('malipopay/checkout', CheckoutController::class)
            ->name('malipopay.checkout');
    }

    protected function registerBladeDirectives(): void
    {
        $blade = $this->app['blade.compiler'];

        // @malipopayCheckout(['amount' => 10000, 'phone' => '255712345678'])
        $blade->directive('malipopayCheckout', function ($expression) {
            return "<?php echo \\Malipopay\\Laravel\\Blade\\Directives::checkoutButton($expression); ?>";
        });

        // @malipopayAmount($amount, 'TZS')
        $blade->directive('malipopayAmount', function ($expression) {
            return "<?php echo \\Malipopay\\Laravel\\Blade\\Directives::formatAmount($expression); ?>";
        });
    }

    public function provides(): array
    {
        return ['malipopay', MalipopayClient::class, MalipopayManager::class];
    }
}
