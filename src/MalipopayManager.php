<?php

namespace Malipopay\Laravel;

use Malipopay\Exceptions\AuthenticationException;
use Malipopay\Exceptions\PermissionException;
use Malipopay\Malipopay as MalipopayClient;
use Malipopay\Laravel\Models\MalipopayPayment;

/**
 * High-level manager that wraps the raw SDK client with Laravel-aware
 * helpers: auto-persist payments to the database, dispatch events,
 * etc.
 */
class MalipopayManager
{
    public function __construct(protected MalipopayClient $client)
    {
    }

    /**
     * Get the underlying Malipopay SDK client.
     */
    public function client(): MalipopayClient
    {
        return $this->client;
    }

    /**
     * Collect a mobile money payment and persist it as a MalipopayPayment.
     */
    public function collect(array $params): MalipopayPayment
    {
        $response = $this->client->payments->collect($params);

        return $this->persistPayment($response, 'COLLECTION', $params);
    }

    /**
     * Send money out and persist the record.
     *
     * Needs a dashboard sign-in, not open to API keys yet. This package signs in
     * with an API key, so Malipopay refuses the call and no money is sent.
     *
     * @throws AuthenticationException|PermissionException
     */
    public function disburse(array $params): MalipopayPayment
    {
        try {
            $response = $this->client->payments->disburse($params);
        } catch (AuthenticationException|PermissionException $e) {
            throw new ($e::class)('Malipopay refused this payout, and no money was sent. Payouts need a dashboard sign-in and are not open to API keys yet. Make it at https://app.malipopay.co.tz. The answer was: '.$e->getMessage());
        }

        return $this->persistPayment($response, 'DISBURSEMENT', $params);
    }

    /**
     * Create a payment link and persist the record.
     */
    public function createPaymentLink(array $params): MalipopayPayment
    {
        $response = $this->client->payments->createLink($params);

        return $this->persistPayment($response, 'LINK', $params);
    }

    /**
     * Verify a payment by reference and update the local record if present.
     */
    public function verify(string $reference): MalipopayPayment
    {
        $response = $this->client->payments->verify($reference);
        $data = $this->extractData($response);

        /** @var MalipopayPayment $model */
        $model = config('malipopay.models.payment', MalipopayPayment::class);

        $payment = $model::where('reference', $reference)->first();

        if ($payment) {
            $payment->update([
                // Malipopay's status stays "paid" after a refund.
                'status' => $payment->isReturned() ? $payment->status : $data['status'] ?? $payment->status,
                // With the refund, and the time of the last webhook message, which tells an old one from a new one.
                'response' => $data + array_intersect_key($payment->response ?? [], ['timestamp' => 1, 'refund' => 1]),
            ]);
            return $payment;
        }

        return $this->persistPayment($response, 'VERIFY', ['reference' => $reference]);
    }

    protected function persistPayment($response, string $type, array $requestParams): MalipopayPayment
    {
        $data = $this->extractData($response);

        /** @var MalipopayPayment $model */
        $model = config('malipopay.models.payment', MalipopayPayment::class);

        return $model::updateOrCreate(
            ['reference' => $data['reference'] ?? ($requestParams['reference'] ?? uniqid('pay_'))],
            [
                'type' => $type,
                'amount' => $data['amount'] ?? $requestParams['amount'] ?? 0,
                'currency' => $data['currency'] ?? 'TZS',
                'phone_number' => $requestParams['phoneNumber'] ?? ($data['customer']['phoneNumber'] ?? null),
                'description' => $requestParams['description'] ?? null,
                'status' => $data['status'] ?? 'PENDING',
                'link' => $data['link'] ?? null,
                'request' => $requestParams,
                'response' => $data,
            ]
        );
    }

    protected function extractData($response): array
    {
        if (is_array($response)) {
            return $response['data'] ?? $response;
        }
        return [];
    }

    /**
     * Forward any unknown method calls to the underlying client.
     *
     * Lets you do $manager->payments->list(), $manager->customers->get(), etc.
     */
    public function __get(string $name)
    {
        return $this->client->{$name};
    }

    public function __call(string $method, array $arguments)
    {
        return $this->client->{$method}(...$arguments);
    }
}
