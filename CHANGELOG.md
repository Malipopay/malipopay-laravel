# Changelog

## 1.1.0 (not released yet)

Needs `malipopay/malipopay-php` 1.2 or newer.

### Do this when you upgrade

- **The checkout button no longer uses your `/api/payments` route.** It posts to the package's own route, `POST /malipopay/checkout`, and the amount is the one your server put in `@malipopayCheckout`. Remove your old route. If something else still uses it, take the amount there from your own order, not from the request.
- **If you published `config/malipopay.php`, change `env('MALIPOPAY_TIMEOUT', 30)` to `env('MALIPOPAY_TIMEOUT')`.** 30 seconds is too short for a payment.
- **Use a cache with locks that all your servers share (`CACHE_STORE`).** `redis`, `memcached`, or `database` with the `cache_locks` table. The package now needs the locks for webhooks: without them it answers every message with `500`.

### Fixed

- **The amount of the checkout button is fixed on your server.** The page carries the order encrypted, and a changed one is refused. An amount that is not a whole number of shillings, such as `'10,000'`, and a currency other than TZS throw an error when the page is made.
- **One click sends one request.** With two buttons on a page, one click sent two, and the customer could get two payment prompts. One button now makes one payment, however often it is clicked.
- **`PaymentCompleted`, `PaymentFailed` and `DisbursementCompleted` fire.** 1.0.0 looked for a message that Malipopay never sends, with the details in `data` and names such as `payment.completed`, so none of them ever fired.
- **A paid payment counts as completed.** `isCompleted()` and `completed()` looked for `COMPLETED`. Malipopay says `SUCCESSFUL` or `PAID`, and both count now. `status` holds what Malipopay sends.
- **`PaymentCompleted` fires only for the whole amount.** It does not fire for a part payment, or when the money is less than what your shop asked for. Compare the amount with your own order too: the README's example now does.
- A message that arrives twice is handled once, also when both copies arrive at the same moment.
- **A part refund leaves the payment completed.** `payment.refunded` also comes when only a part of the money goes back. `PaymentFailed` fires only when everything went back. The refund is in `response['refund']`, and `isReturned()` tells you that everything went back.
- `verify()` no longer turns a refunded payment back into a paid one.
- **An old message no longer changes a payment.** When `payment.confirmed` comes again after the refund, the payment stays refunded.
- When one of your listeners throws an error, the answer is now `500`, so Malipopay sends the message again. 1.0.0 answered `200`, and the message was lost.

### Changed

- Laravel 13 is supported, on PHP 8.3 and newer.
- `disburse()` says what is wrong. An API key cannot send money out yet, so Malipopay refuses the call. The exception now tells you that, instead of only "401" or "403".
- **A payment is sent once.** This comes with the PHP SDK 1.2. `retries` now applies to reads only.
- The timeout is empty by default: a read then waits 30 seconds and a payment 65.
- `isFailed()` is also true for `REFUND` and `USER_REJECTED`.
- `isPending()` and `pending()` now mean: not paid and not closed. `PROCESSING`, `PARTIAL` and the like count as pending.

### Guides

- `Malipopay::customers->list()` is not valid PHP. Use `Malipopay::client()->customers`.

## 1.0.0 (2026-04-21)

Initial release of the Malipopay Laravel package.

- Service Provider with auto-discovery
- `Malipopay` facade and `MalipopayManager` with DB persistence
- `MalipopayPayment` Eloquent model + migration
- `MalipopayWebhookEvent` model for audit/debug
- Webhook route `/webhooks/malipopay` with signature verification
- Events: `PaymentCompleted`, `PaymentFailed`, `DisbursementCompleted`, `WebhookReceived`
- Blade directives: `@malipopayCheckout`, `@malipopayAmount`
- Artisan commands: `malipopay:install`, `malipopay:test`
- Tests covering config, models, and webhook flow
- Supports Laravel 10, 11, and 12 on PHP 8.1+
