<?php

namespace Malipopay\Laravel\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Malipopay\Laravel\Events\PaymentCompleted;
use Malipopay\Laravel\Events\PaymentFailed;
use Malipopay\Laravel\Events\WebhookReceived;
use Malipopay\Laravel\Models\MalipopayPayment;
use Malipopay\Laravel\Models\MalipopayWebhookEvent;
use Malipopay\Laravel\Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function sign(string $payload, string $secret = 'whsec_test_secret'): string
    {
        return 'sha256='.hash_hmac('sha256', $payload, $secret);
    }

    public function test_rejects_invalid_signature(): void
    {
        $payload = json_encode(['type' => 'payment.completed', 'data' => ['reference' => 'PAY-1']]);

        $response = $this->call(
            'POST',
            '/webhooks/malipopay',
            [],
            [],
            [],
            ['HTTP_X-Malipopay-Signature' => 'invalid'],
            $payload
        );

        $response->assertStatus(400);
    }

    public function test_accepts_valid_signature_and_dispatches_event(): void
    {
        Event::fake([PaymentCompleted::class, WebhookReceived::class]);

        $payload = json_encode([
            'type' => 'payment.completed',
            'data' => ['reference' => 'PAY-abc', 'amount' => 10000, 'currency' => 'TZS'],
            'timestamp' => '2026-04-21T10:00:00Z',
        ]);

        $response = $this->call(
            'POST',
            '/webhooks/malipopay',
            [],
            [],
            [],
            [
                'HTTP_X-Malipopay-Signature' => $this->sign($payload),
                'CONTENT_TYPE' => 'application/json',
            ],
            $payload
        );

        $response->assertStatus(200);
        Event::assertDispatched(WebhookReceived::class);
        Event::assertDispatched(PaymentCompleted::class);

        $this->assertDatabaseHas('malipopay_payments', [
            'reference' => 'PAY-abc',
            'status' => 'COMPLETED',
        ]);
    }

    public function test_stores_webhook_event(): void
    {
        $payload = json_encode([
            'type' => 'payment.completed',
            'data' => ['reference' => 'PAY-xyz'],
        ]);

        $this->call(
            'POST',
            '/webhooks/malipopay',
            [],
            [],
            [],
            ['HTTP_X-Malipopay-Signature' => $this->sign($payload)],
            $payload
        );

        $this->assertDatabaseHas('malipopay_webhook_events', [
            'event_type' => 'payment.completed',
            'reference' => 'PAY-xyz',
            'verified' => true,
        ]);
    }

    public function test_payment_failed_event_for_failed_status(): void
    {
        Event::fake([PaymentFailed::class]);

        $payload = json_encode([
            'type' => 'payment.failed',
            'data' => ['reference' => 'PAY-fail'],
        ]);

        $this->call(
            'POST',
            '/webhooks/malipopay',
            [],
            [],
            [],
            ['HTTP_X-Malipopay-Signature' => $this->sign($payload)],
            $payload
        );

        Event::assertDispatched(PaymentFailed::class);
    }
}
