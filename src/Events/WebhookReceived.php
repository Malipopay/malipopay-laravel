<?php

namespace Malipopay\Laravel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Catch-all event dispatched for every verified webhook. Use this if you
 * want to handle events the package does not have a dedicated event for.
 */
class WebhookReceived
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public string $type, public array $payload)
    {
    }
}
