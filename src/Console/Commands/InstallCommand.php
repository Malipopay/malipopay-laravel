<?php

namespace Malipopay\Laravel\Console\Commands;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'malipopay:install {--force : Overwrite existing config and migrations}';

    protected $description = 'Install the Malipopay Laravel package (config + migrations)';

    public function handle(): int
    {
        $this->info('Installing Malipopay Laravel package...');

        $this->call('vendor:publish', [
            '--tag' => 'malipopay-config',
            '--force' => $this->option('force'),
        ]);

        $this->call('vendor:publish', [
            '--tag' => 'malipopay-migrations',
            '--force' => $this->option('force'),
        ]);

        if ($this->confirm('Run migrations now?', true)) {
            $this->call('migrate');
        }

        $this->newLine();
        $this->line('  <fg=green>✓</> Malipopay installed.');
        $this->line('  <fg=yellow>→</> Add these to your .env file:');
        $this->newLine();
        $this->line('     MALIPOPAY_API_KEY=your_api_key_here');
        $this->line('     MALIPOPAY_ENVIRONMENT=uat          # or production');
        $this->line('     MALIPOPAY_WEBHOOK_SECRET=your_webhook_secret');
        $this->newLine();
        $this->line('  <fg=yellow>→</> Docs: <options=underscore>https://developers.malipopay.co.tz</>');
        $this->newLine();

        return self::SUCCESS;
    }
}
