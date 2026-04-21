<?php

namespace Malipopay\Laravel\Console\Commands;

use Illuminate\Console\Command;
use Malipopay\Laravel\Facades\Malipopay;

class TestPaymentCommand extends Command
{
    protected $signature = 'malipopay:test
        {phone : Phone number in 255XXXXXXXXX format}
        {--amount=100 : Amount in TZS}
        {--description=Test payment : Description}';

    protected $description = 'Send a test payment collection (use UAT environment)';

    public function handle(): int
    {
        $phone = $this->argument('phone');
        $amount = (int) $this->option('amount');
        $description = $this->option('description');

        $env = config('malipopay.environment');
        if ($env === 'production' && ! $this->confirm("You're about to send a REAL payment of TZS {$amount} to {$phone}. Continue?", false)) {
            $this->warn('Cancelled.');
            return self::SUCCESS;
        }

        $this->info("Collecting TZS {$amount} from {$phone} ({$env})...");

        try {
            $payment = Malipopay::collect([
                'description' => $description,
                'amount' => $amount,
                'phoneNumber' => $phone,
            ]);

            $this->newLine();
            $this->line("  <fg=green>✓</> Payment initiated");
            $this->line("    Reference: <options=bold>{$payment->reference}</>");
            $this->line("    Status:    {$payment->status}");
            if ($payment->link) {
                $this->line("    Link:      {$payment->link}");
            }
            $this->newLine();

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Payment failed: {$e->getMessage()}");
            return self::FAILURE;
        }
    }
}
