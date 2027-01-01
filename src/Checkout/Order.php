<?php

namespace Malipopay\Laravel\Checkout;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * What one checkout button asks for, encrypted with the application's own key.
 * The browser carries it, but cannot read or change it.
 */
class Order
{
    /** In seconds. A page older than this has to be loaded again, so an old price is not paid. */
    public const LIFETIME = 86400;

    public static function seal(array $params): string
    {
        $amount = (int) ($params['amount'] ?? 0);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('@malipopayCheckout needs an amount above 0.');
        }
        $id = (string) Str::uuid();

        return Crypt::encryptString(json_encode([
            'id' => $id,
            'expires' => now()->getTimestamp() + self::LIFETIME,
            'payment' => [
                'amount' => $amount,
                'phoneNumber' => (string) ($params['phone'] ?? ''),
                'description' => (string) ($params['description'] ?? 'Payment'),
                'reference' => (string) ($params['reference'] ?? $id),
            ],
        ], JSON_THROW_ON_ERROR));
    }

    /** Null when it was changed, is too old, or was never ours. */
    public static function open(mixed $sealed): ?array
    {
        try {
            $order = json_decode(Crypt::decryptString(is_string($sealed) ? $sealed : ''), true);
        } catch (DecryptException) {
            return null;
        }

        return isset($order['id'], $order['payment']) && ($order['expires'] ?? 0) > now()->getTimestamp() ? $order : null;
    }
}
