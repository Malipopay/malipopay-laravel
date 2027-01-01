<?php

namespace Malipopay\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Malipopay\Laravel\Models\MalipopayPayment collect(array $params)
 * @method static \Malipopay\Laravel\Models\MalipopayPayment disburse(array $params) Not open to API keys yet
 * @method static \Malipopay\Laravel\Models\MalipopayPayment createPaymentLink(array $params)
 * @method static \Malipopay\Laravel\Models\MalipopayPayment verify(string $reference)
 * @method static \Malipopay\Malipopay client()
 *
 * @property-read \Malipopay\Resources\Payments    $payments
 * @property-read \Malipopay\Resources\Customers   $customers
 * @property-read \Malipopay\Resources\Invoices    $invoices
 * @property-read \Malipopay\Resources\Products    $products
 * @property-read \Malipopay\Resources\Transactions $transactions
 * @property-read \Malipopay\Resources\Account     $account
 * @property-read \Malipopay\Resources\Sms         $sms
 * @property-read \Malipopay\Resources\References  $references
 */
class Malipopay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Malipopay\Laravel\MalipopayManager::class;
    }
}
