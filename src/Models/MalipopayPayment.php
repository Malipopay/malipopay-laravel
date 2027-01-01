<?php

namespace Malipopay\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $reference
 * @property string $type         COLLECTION | DISBURSEMENT | LINK | VERIFY
 * @property int $amount
 * @property string $currency
 * @property string|null $phone_number
 * @property string|null $description
 * @property string $status       As Malipopay sends it: PENDING, SUCCESSFUL, PAID, PARTIAL, FAILED, ...
 * @property string|null $link
 * @property array|null $request
 * @property array|null $response
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class MalipopayPayment extends Model
{
    protected $table = 'malipopay_payments';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'integer',
        'request' => 'array',
        'response' => 'array',
    ];

    public const TYPE_COLLECTION = 'COLLECTION';
    public const TYPE_DISBURSEMENT = 'DISBURSEMENT';
    public const TYPE_LINK = 'LINK';

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_REVERSED = 'REVERSED';
    public const STATUS_CANCELLED = 'CANCELLED';

    /** The money arrived. COMPLETED is what version 1.0 wrote. */
    public const COMPLETED_STATUSES = ['SUCCESSFUL', 'PAID', self::STATUS_COMPLETED];

    /** The money went back. */
    public const RETURNED_STATUSES = ['REFUNDED', 'REFUND', self::STATUS_REVERSED];

    /** Closed without payment, or the money went back. */
    public const FAILED_STATUSES = [
        self::STATUS_FAILED, 'REJECTED', 'CUSTOMER_REJECTED', 'USER_REJECTED', self::STATUS_CANCELLED, 'EXPIRED',
        ...self::RETURNED_STATUSES,
    ];

    /** Still open, and so is every status this version does not know. */
    public function isPending(): bool
    {
        return ! $this->isCompleted() && ! $this->isFailed();
    }

    public function isCompleted(): bool
    {
        return in_array($this->status, self::COMPLETED_STATUSES, true);
    }

    public function isFailed(): bool
    {
        return in_array($this->status, self::FAILED_STATUSES, true);
    }

    /** Everything that was paid went back. After a part refund the payment stays completed. */
    public function isReturned(): bool
    {
        return in_array($this->status, self::RETURNED_STATUSES, true);
    }

    public function scopePending($query)
    {
        return $query->whereNotIn('status', [...self::COMPLETED_STATUSES, ...self::FAILED_STATUSES]);
    }

    public function scopeCompleted($query)
    {
        return $query->whereIn('status', self::COMPLETED_STATUSES);
    }
}
