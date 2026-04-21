<?php

namespace Malipopay\Laravel;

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
     * Disburse funds and persist the record.
     */
    public function disburse(array $params): MalipopayPayment
    {
        $response = $this->client->payments->disburse($params);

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
                'status' => $data['status'] ?? $payment->status,
                'response' => $data,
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
