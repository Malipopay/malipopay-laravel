# Changelog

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
