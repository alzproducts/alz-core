<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Models\OrderRefund;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $staff_refund_id
 * @property string $step
 * @property string $reason
 * @property CarbonImmutable $created_at
 * @property StaffRefundModel $refund
 */
final class FailedRefundModel extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'shopwired.failed_refunds';

    protected $guarded = [];

    /**
     * @return BelongsTo<StaffRefundModel, $this>
     */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(StaffRefundModel::class, 'staff_refund_id');
    }

    #[Override]
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
