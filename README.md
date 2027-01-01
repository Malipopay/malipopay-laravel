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
    'reference' => 'ORDER-1234', // your own, so you can find the payment again
]);

// $payment is an Eloquent MalipopayPayment model, saved in your database
echo $payment->reference;
echo $payment->status;
echo $payment->link;
```

### When a payment gets no clear answer

**A timeout or a `504` on a payment means "not known".** It does not cancel the payment, and the customer may still get the prompt and pay. Read the payment by its reference, and never send it again. The SDK throws a `ConnectionException` or an `ApiException`. Look for your own reference:

```php
use Malipopay\Exceptions\ApiException;
use Malipopay\Exceptions\ConnectionException;

try {
    Malipopay::collect($params);
} catch (ConnectionException|ApiException $e) {
    $found = Malipopay::client()->payments->search(['customerReference' => $params['reference']]);
    // $found['docs'] holds the payment: follow its status. Empty: look again in a few minutes.
}
```

### Payouts

`Malipopay::disburse()` needs a dashboard sign-in and is not open to API keys yet. It throws an exception that says so, and no money is sent. Make payouts in the [dashboard](https://app.malipopay.co.tz) for now. Their webhooks do arrive, so `DisbursementCompleted` works.

The PHP SDK has more calls like this. They are listed in [its README](https://github.com/Malipopay/malipopay-php#calls-that-need-a-dashboard-sign-in).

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
$malipopay = Malipopay::client();

$customer = $malipopay->customers->get($customerId);
$invoice = $malipopay->invoices->create([...]);
$malipopay->sms->send([...]);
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
        $message = $event->webhookPayload;
        $order = Order::firstWhere('number', $message['customerReference']); // the reference you sent
        if (! $order || $message['amount'] < $order->total) {
            return; // not one of your orders, or not the whole amount
        }

        $order->markPaid($event->payment->reference); // yours: once per order
    }
}
```

**Always compare the amount with your own order.** The package already holds the event back when the money is less than the amount you asked for. It can only do that for a payment your shop made through this package, and only your order knows the right price.

### Available events

| Event | Fired when | Malipopay's message |
|-------|-----------|------|
| `PaymentCompleted` | The whole amount you asked for arrived | `payment.confirmed`, status `SUCCESSFUL` or `PAID` |
| `PaymentFailed` | A collection failed, everything that was paid went back, or a payout failed. `$event->payment->type` says which | `payment.failed`, `payment.refunded`, `payout.failed` |
| `DisbursementCompleted` | A payout arrived | `payout.confirmed` |
| `WebhookReceived` | Every verified message, also one this version does not know | all |

When only part of the amount has arrived, `payment.confirmed` comes with the status `PARTIAL`. `PaymentCompleted` does not fire then. Listen to `WebhookReceived` if you accept payment in parts:

```php
public function handle(WebhookReceived $event): void
{
    if ($event->type === 'payment.confirmed' && $event->payload['status'] === 'PARTIAL') {
        // $event->payload['amount'] is what was paid
    }
}
```

### Part of the money goes back

`payment.refunded` also comes when only a part was refunded, and its `amount` is what went back. The package compares that with what was paid:

- **A part:** the payment stays completed, and `PaymentFailed` does not fire. Listen to `WebhookReceived` if your order has to know.
- **Everything:** the status becomes `REFUNDED`, and `PaymentFailed` fires.

The last refund is in `$payment->response['refund']`, and `$payment->isReturned()` is true when everything went back. When the package knows neither what was paid nor what was asked, it treats the refund as the whole payment.

The message itself is described in the [PHP SDK's webhook guide](https://github.com/Malipopay/malipopay-php/blob/main/docs/webhooks.md).

### The same message again

Malipopay waits 30 seconds for a `2xx` answer. Without one, it sends the same message again, up to 5 times in all: after 1 minute, 5 minutes, 15 minutes and 1 hour. If one of your listeners throws an error, the package answers `500`, so the message comes again and your listeners run again. Put slow work in a queue.

A message that was handled is not handled twice. The package knows this from the stored messages, so keep `MALIPOPAY_STORE_WEBHOOKS` on.

Two copies can arrive at the same moment. The package handles one message at a time for each payment and answers the other with `503`, so it comes again. This needs a cache that all your servers share and that has locks, such as `redis`, `database` or `memcached` (`CACHE_STORE`). The lock lasts 2 minutes, which is one more reason to put slow work in a queue.

An old message can arrive late. The package compares the `timestamp` of the messages, and an older one does not change the payment: a late `payment.confirmed` does not complete a payment that was refunded after it. Only `WebhookReceived` still fires for it, so compare `$event->payload['timestamp']` yourself if you use that event to change an order.

### When you change the webhook secret

The old and the new secret can work side by side for a time. Every message then carries two signatures: `X-Malipopay-Signature`, made with the old secret, and `X-Malipopay-Signature-New`, made with the new one. This package checks the first. So keep the old secret in `.env` until that time ends, then put the new one in. A message refused in between comes again, as described above.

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

`isCompleted()` and `completed()` are true for `SUCCESSFUL` and `PAID`. Use them instead of comparing `status` yourself.

## Blade Directives

```blade
{{-- Insert a checkout button --}}
@malipopayCheckout(['amount' => 10000, 'phone' => '255712345678', 'description' => 'Order #1234', 'reference' => 'ORDER-1234'])

{{-- Format an amount --}}
<span>@malipopayAmount(10000)</span>        {{-- TZS 10,000 --}}
<span>@malipopayAmount(10000, 'USD')</span> {{-- USD 10,000 --}}
```

### The checkout button

A click sends the customer a payment prompt and opens the payment link. You write no route for it: the package has its own, `POST /malipopay/checkout`.

- **The amount is fixed on your server, when the page is made.** Take it from your own order, as in `'amount' => $order->total`, never from `request()`. The page carries it encrypted with your `APP_KEY`, and a changed one is refused.
- The amount has to be a whole number of shillings, such as `10000`, `10000.0` or `'10000'`. Anything else, such as `'10,000'` or `'1500.75'`, throws an error when the page is made. So does a `currency` other than TZS: a payment link is always in TZS.
- One button makes one payment. Clicking again opens the same payment. Loading the page again makes a new button, so do not show it for an order that is already paid.
- **Do not serve the page from a shared page cache.** Every visitor would get the same button, and so the same payment.
- The page works for 24 hours. After that it has to be loaded again.
- The click is not the payment. Fulfil the order on `PaymentCompleted`.
- It needs a cache that all your servers share (`CACHE_STORE`), and the package's routes (`MALIPOPAY_REGISTER_ROUTES`).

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
- Timeout, and how often a read is repeated. Leave the timeout empty: a read waits 30 seconds and a payment 65. A payment is always sent once
- Webhook path, signature header, and event storage
- Which Eloquent model to use (extend `MalipopayPayment`)
- Whether to auto-register webhook routes

## Requirements

- PHP 8.1+
- Laravel 10, 11, 12, or 13 (Laravel 13 needs PHP 8.3)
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
