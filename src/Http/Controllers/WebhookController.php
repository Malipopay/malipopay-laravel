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
            $eventType = $payload['event'] ?? 'unknown';
            $reference = $payload['reference'] ?? null;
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

        if ($stored && $this->handledBefore($stored)) {
            return response()->json(['received' => true], 200);
        }

        try {
            $this->dispatchEvent($eventType, $payload, $reference);
            $stored?->update(['processed' => true]);
        } catch (\Throwable $e) {
            Log::error('Malipopay webhook handler error', ['error' => $e->getMessage(), 'event' => $eventType]);
            $stored?->update(['error' => $e->getMessage()]);

            // Not a 2xx, so Malipopay sends the message again later.
            return response()->json(['error' => 'Not handled, please send it again'], 500);
        }

        return response()->json(['received' => true], 200);
    }

    /**
     * Malipopay can send the same message more than once. The time and the
     * signature over it may differ; everything else is the same.
     */
    protected function handledBefore(MalipopayWebhookEvent $message): bool
    {
        $content = fn (array $payload) => array_diff_key($payload, ['timestamp' => 1, 'payloadSignature' => 1]);

        return MalipopayWebhookEvent::where('reference', $message->reference)
            ->where('event_type', $message->event_type)
            ->where('processed', true)
            ->get()
            ->contains(fn ($earlier) => $content($earlier->payload) == $content($message->payload));
    }

    protected function dispatchEvent(string $type, array $payload, ?string $reference): void
    {
        event(new WebhookReceived($type, $payload));

        $isPayout = str_starts_with($type, 'payout.');
        if (! $reference || ! ($isPayout || str_starts_with($type, 'payment.'))) {
            return;
        }

        $paymentModel = config('malipopay.models.payment', MalipopayPayment::class);
        $payment = $paymentModel::firstOrNew(['reference' => $reference]);

        // An old failure or part payment can arrive late, after the customer has paid it all.
        if ($payment->isCompleted() && in_array($type, ['payment.failed', 'payment.confirmed'], true)
            && ! in_array($payload['status'] ?? null, MalipopayPayment::COMPLETED_STATUSES, true)) {
            return;
        }

        if (! $payment->exists) {
            $payment->fill([
                'type' => $isPayout ? MalipopayPayment::TYPE_DISBURSEMENT : MalipopayPayment::TYPE_COLLECTION,
                'amount' => $payload['amount'] ?? 0,
                'phone_number' => $payload['customer']['phoneNumber'] ?? null,
            ]);
        }
        $payment->fill([
            'status' => $payload['status'] ?? $payment->status ?? MalipopayPayment::STATUS_PENDING,
            'response' => array_merge($payment->response ?? [], $payload),
        ])->save();

        match (true) {
            $type === 'payout.confirmed' => event(new DisbursementCompleted($payment, $payload)),
            $type === 'payment.confirmed' && $this->paidInFull($payment, $payload) => event(new PaymentCompleted($payment, $payload)),
            in_array($type, ['payment.failed', 'payment.refunded', 'payout.failed'], true) => event(new PaymentFailed($payment, $payload)),
            default => null,
        };
    }

    /**
     * Malipopay also sends payment.confirmed when only part of the money has
     * arrived. So the status has to say paid, and the money has to cover what
     * this shop asked for. A payment that was not made here has no such amount:
     * its listener compares with the order.
     */
    protected function paidInFull(MalipopayPayment $payment, array $payload): bool
    {
        $asked = $payment->request['amount'] ?? null;
        $received = $payload['amount'] ?? 0;
        if ($payment->isCompleted() && $asked !== null && $received < $asked) {
            Log::warning('Malipopay payment is less than was asked', ['reference' => $payment->reference, 'asked' => $asked, 'received' => $received]);

            return false;
        }

        return $payment->isCompleted();
    }
}
