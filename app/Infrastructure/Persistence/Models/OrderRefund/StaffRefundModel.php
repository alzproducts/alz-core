<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\OrderRefund;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $linnworks_refund_id
 * @property string $linnworks_order_id
 * @property int $order_external_id
 * @property int $order_reference
 * @property int $amount_pence
 * @property string $state
 * @property int|null $shopwired_refund_id
 * @property CarbonImmutable $queued_at
 * @property CarbonImmutable|null $sending_at
 * @property int $looks
 * @property CarbonImmutable|null $next_look_at
 * @property CarbonImmutable|null $linnworks_actioned_at
 * @property CarbonImmutable|null $status_set_at
 * @property CarbonImmutable|null $receipt_created_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class StaffRefundModel extends Model
{
    use HasUuids;

    protected $table = 'shopwired.staff_refunds';

    protected $guarded = [];

    #[Override]
    protected function casts(): array
    {
        return [
            'linnworks_refund_id' => 'integer',
            'order_external_id' => 'integer',
            'order_reference' => 'integer',
            'amount_pence' => 'integer',
            'shopwired_refund_id' => 'integer',
            'queued_at' => 'immutable_datetime',
            'sending_at' => 'immutable_datetime',
            'looks' => 'integer',
            'next_look_at' => 'immutable_datetime',
            'linnworks_actioned_at' => 'immutable_datetime',
            'status_set_at' => 'immutable_datetime',
            'receipt_created_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
