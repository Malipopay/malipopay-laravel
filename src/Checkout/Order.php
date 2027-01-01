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

    /** Far above any payment, and small enough to be exact as a float. */
    private const MAX_AMOUNT = 1_000_000_000_000;

    public static function seal(array $params): string
    {
        $amount = self::amount($params);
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

    /**
     * What the button charges, in TZS. A price that PHP would quietly cut,
     * such as (int) "10,000" which is 10, is a mistake in the page.
     */
    public static function amount(array $params): int
    {
        // A payment link has no currency: Malipopay would charge the number in TZS.
        if (($params['currency'] ?? 'TZS') !== 'TZS') {
            throw new \InvalidArgumentException('@malipopayCheckout takes payments in TZS only.');
        }

        $amount = $params['amount'] ?? null;
        $whole = is_int($amount)
            || (is_float($amount) && floor($amount) === $amount)
            || (is_string($amount) && ctype_digit($amount));
        if (! $whole || $amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new \InvalidArgumentException('@malipopayCheckout needs an amount above 0 in whole shillings, without commas or decimals.');
        }

        return (int) $amount;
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
