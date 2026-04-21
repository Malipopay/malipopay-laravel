<?php

namespace Malipopay\Laravel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Malipopay\Laravel\Models\MalipopayPayment;

class DisbursementCompleted
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public MalipopayPayment $payment, public array $webhookPayload = [])
    {
    }
}
