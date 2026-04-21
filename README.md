# Malipopay Laravel Package

Official Laravel integration for [Malipopay](https://malipopay.co.tz). Service Provider, Facade, Eloquent models, Blade directives, webhook handling, and artisan commands for accepting payments in Tanzania via Mobile Money, Bank Transfer, USSD, and Card.

Wraps the [malipopay/malipopay-php](https://packagist.org/packages/malipopay/malipopay-php) SDK with Laravel conveniences.

## Installation

```bash
composer require malipopay/laravel
```

Install the config and migrations:

```bash
php artisan malipopay:install
```

Add to `.env`:

```env
MALIPOPAY_API_KEY=your_api_key_here
MALIPOPAY_ENVIRONMENT=uat
MALIPOPAY_WEBHOOK_SECRET=your_webhook_secret
```

## Quick Start

### Collect a payment

```php
use Malipopay\Laravel\Facades\Malipopay;

$payment = Malipopay::collect([
    'description' => 'Order #1234',
    'amount' => 10000,
    'phoneNumber' => '255712345678',
]);

// $payment is an Eloquent MalipopayPayment model — already saved in your DB
echo $payment->reference;
echo $payment->status;
echo $payment->link;
```

### Disburse funds

```php
Malipopay::disburse([
    'description' => 'Salary payment',
    'amount' => 50000,
    'phoneNumber' => '255712345678',
]);
```

### Verify a payment

```php
$payment = Malipopay::verify('PAY-abc123');
```

### Create a payment link

```php
$link = Malipopay::createPaymentLink([
    'amount' => 25000,
    'phoneNumber' => '255712345678',
]);

return redirect($link->link);
```

### Access any resource from the underlying SDK

```php
$customers = Malipopay::customers->list();
$invoice = Malipopay::invoices->create([...]);
Malipopay::sms->send([...]);
```

## Webhooks

The package registers a POST route at `/webhooks/malipopay` automatically (configurable). It verifies the signature, stores the event, updates the payment model, and fires Laravel events you can listen to.

### Listen to events

```php
// app/Providers/EventServiceProvider.php
use Malipopay\Laravel\Events\PaymentCompleted;
use Malipopay\Laravel\Events\PaymentFailed;
use App\Listeners\FulfillOrder;

protected $listen = [
    PaymentCompleted::class => [FulfillOrder::class],
    PaymentFailed::class => [NotifyCustomerPaymentFailed::class],
];
```

### Listener example

```php
use Malipopay\Laravel\Events\PaymentCompleted;

class FulfillOrder
{
    public function handle(PaymentCompleted $event): void
    {
        $payment = $event->payment; // MalipopayPayment model
        // update your order, send confirmation email, etc.
    }
}
```

### Available events

| Event | Fired when |
|-------|-----------|
| `PaymentCompleted` | Collection successfully completed |
| `PaymentFailed` | Collection failed, reversed, or cancelled |
| `DisbursementCompleted` | Disbursement successfully completed |
| `WebhookReceived` | Catch-all, fired for every verified webhook |

## Eloquent Model

`MalipopayPayment` stores every payment made through the package.

```php
use Malipopay\Laravel\Models\MalipopayPayment;

$pending = MalipopayPayment::pending()->count();
$completed = MalipopayPayment::completed()->whereDate('created_at', today())->sum('amount');
$payment = MalipopayPayment::where('reference', 'PAY-123')->first();

if ($payment->isCompleted()) {
    // ...
}
```

## Blade Directives

```blade
{{-- Insert a checkout button --}}
@malipopayCheckout(['amount' => 10000, 'phone' => '255712345678', 'description' => 'Order #1234'])

{{-- Format an amount --}}
<span>@malipopayAmount(10000)</span>        {{-- TZS 10,000 --}}
<span>@malipopayAmount(10000, 'USD')</span> {{-- USD 10,000 --}}
```

## Artisan Commands

```bash
# Install config and migrations
php artisan malipopay:install

# Send a test payment (use UAT)
php artisan malipopay:test 255712345678 --amount=100 --description="Test"
```

## Configuration

After publishing the config file (`config/malipopay.php`), you can customize:

- API key and environment
- Timeout and retry behavior
- Webhook path, signature header, and event storage
- Which Eloquent model to use (extend `MalipopayPayment`)
- Whether to auto-register webhook routes

## Requirements

- PHP 8.1+
- Laravel 10, 11, or 12
- Malipopay API key ([get one here](https://app.malipopay.co.tz))

## License

MIT

---

## See Also

| SDK | Install |
|-----|---------|
| [Laravel (this package)](https://github.com/Malipopay/malipopay-laravel) | `composer require malipopay/laravel` |
| [PHP (raw SDK)](https://github.com/Malipopay/malipopay-php) | `composer require malipopay/malipopay-php` |
| [Node.js](https://github.com/Malipopay/malipopay-node) | `npm install malipopay` |
| [Python](https://github.com/Malipopay/malipopay-python) | `pip install malipopay` |
| [Java](https://github.com/Malipopay/malipopay-java) | Maven / Gradle |
| [.NET](https://github.com/Malipopay/malipopay-dotnet) | `dotnet add package Malipopay` |
| [Ruby](https://github.com/Malipopay/malipopay-ruby) | `gem install malipopay` |
| [Flutter/Dart](https://github.com/Malipopay/malipopay-flutter) | `flutter pub add malipopay` |
| [React](https://github.com/Malipopay/malipopay-react) | `npm install @malipopay/react` |

[API Reference](https://developers.malipopay.co.tz) | [OpenAPI Spec](https://github.com/Malipopay/malipopay-openapi)
