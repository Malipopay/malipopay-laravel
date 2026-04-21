<?php

namespace Malipopay\Laravel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Malipopay\Laravel\Models\MalipopayPayment;

class PaymentFailed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public MalipopayPayment $payment, public array $webhookPayload = [])
    {
    }
}
