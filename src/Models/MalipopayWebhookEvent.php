<?php

namespace Malipopay\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event_type
 * @property string|null $reference
 * @property array $payload
 * @property string|null $signature
 * @property bool $verified
 * @property bool $processed
 * @property string|null $error
 */
class MalipopayWebhookEvent extends Model
{
    protected $table = 'malipopay_webhook_events';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'verified' => 'boolean',
        'processed' => 'boolean',
    ];
}
