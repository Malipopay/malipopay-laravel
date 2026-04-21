<?php

namespace Malipopay\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Malipopay\Laravel\Events\DisbursementCompleted;
use Malipopay\Laravel\Events\PaymentCompleted;
use Malipopay\Laravel\Events\PaymentFailed;
use Malipopay\Laravel\Events\WebhookReceived;
use Malipopay\Laravel\Models\MalipopayPayment;
use Malipopay\Laravel\Models\MalipopayWebhookEvent;
use Malipopay\Malipopay as MalipopayClient;

class WebhookController extends Controller
{
    public function __construct(protected MalipopayClient $client)
    {
    }

    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header(config('malipopay.webhook.signature_header', 'X-Malipopay-Signature'));
        $secret = config('malipopay.webhook.secret');

        $verified = false;
        $payload = [];
        $eventType = 'unknown';
        $reference = null;
        $error = null;

        try {
            if (! $secret) {
                throw new \RuntimeException('Webhook secret not configured');
            }

            $event = $this->client->webhooks->constructEvent($rawBody, $signature ?? '', $secret);
            $verified = true;
            $payload = is_array($event) ? $event : (array) $event;
            $eventType = $payload['type'] ?? 'unknown';
            $reference = $payload['data']['reference'] ?? null;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            Log::warning('Malipopay webhook verification failed', ['error' => $error]);
        }

        // Always store the event if enabled
        $stored = null;
        if (config('malipopay.webhook.store_events', true)) {
            $stored = MalipopayWebhookEvent::create([
                'event_type' => $eventType,
                'reference' => $reference,
                'payload' => $payload ?: ['raw' => $rawBody],
                'signature' => $signature,
                'verified' => $verified,
                'processed' => false,
                'error' => $error,
            ]);
        }

        if (! $verified) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        try {
            $this->dispatchEvent($eventType, $payload, $reference);
            $stored?->update(['processed' => true]);
        } catch (\Throwable $e) {
            Log::error('Malipopay webhook handler error', ['error' => $e->getMessage(), 'event' => $eventType]);
            $stored?->update(['error' => $e->getMessage()]);
            return response()->json(['received' => true, 'error' => $e->getMessage()], 200);
        }

        return response()->json(['received' => true], 200);
    }

    protected function dispatchEvent(string $type, array $payload, ?string $reference): void
    {
        event(new WebhookReceived($type, $payload));

        if (! $reference) {
            return;
        }

        $paymentModel = config('malipopay.models.payment', MalipopayPayment::class);
        $payment = $paymentModel::where('reference', $reference)->first();

        if (! $payment) {
            // Create a record so listeners can react
            $data = $payload['data'] ?? [];
            $payment = $paymentModel::create([
                'reference' => $reference,
                'type' => str_starts_with($type, 'disbursement.') ? 'DISBURSEMENT' : 'COLLECTION',
                'amount' => $data['amount'] ?? 0,
                'currency' => $data['currency'] ?? 'TZS',
                'status' => $this->statusFromEvent($type),
                'response' => $data,
            ]);
        } else {
            $payment->update([
                'status' => $this->statusFromEvent($type),
                'response' => array_merge($payment->response ?? [], $payload['data'] ?? []),
            ]);
        }

        match (true) {
            str_contains($type, 'disbursement.completed') => event(new DisbursementCompleted($payment, $payload)),
            str_contains($type, '.completed') => event(new PaymentCompleted($payment, $payload)),
            str_contains($type, '.failed'), str_contains($type, '.reversed'), str_contains($type, '.cancelled')
                => event(new PaymentFailed($payment, $payload)),
            default => null,
        };
    }

    protected function statusFromEvent(string $type): string
    {
        return match (true) {
            str_contains($type, '.completed'), str_contains($type, '.paid') => 'COMPLETED',
            str_contains($type, '.failed') => 'FAILED',
            str_contains($type, '.reversed') => 'REVERSED',
            str_contains($type, '.cancelled') => 'CANCELLED',
            default => 'PENDING',
        };
    }
}
