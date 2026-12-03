<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Infrastructure\Concerns\AutoDomainMappingTrait;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent model for linnworks.order_refunds, every row and column of Linnworks' [Order_Refund].
 *
 * @property string $id Internal UUID
 * @property string $pk_refund_row_id
 * @property string $fk_order_id
 * @property string|null $reason
 * @property string|null $amount
 * @property string $fk_bank_id
 * @property string|null $fk_order_item_id
 * @property bool $actioned
 * @property bool $accounting_exported
 * @property CarbonImmutable $create_date
 * @property string|null $refund_reference
 * @property int|null $cancellation_quantity
 * @property string|null $fk_order_item_return_id
 * @property CarbonImmutable|null $action_date
 * @property string|null $refund_status
 * @property string|null $channel_reason
 * @property string|null $channel_reason_sec
 * @property int $retry_count
 * @property bool|null $is_shipping_refund
 * @property bool|null $is_additional_refund
 * @property bool $is_channel_initiated
 * @property string|null $sub_status_tag
 * @property int|null $fk_refund_header_id
 * @property int $refunded_unit
 * @property bool|null $internal
 * @property bool|null $ignored_validation
 * @property string|null $reason_category
 * @property string|null $insufficient_refund_tag
 * @property string|null $insufficient_refund_note
 * @property bool|null $header_actioned
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<LinnworksOrderRefundDTO>
 */
final class LinnworksOrderRefundModel extends Model implements EloquentDomainMappableInterface
{
    use AutoDomainMappingTrait;
    use HasUuids;

    protected $table = 'linnworks.order_refunds';

    protected $guarded = [];

    // intentional: Linnworks dates carry fractional seconds; the default format would truncate them.
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'actioned' => 'boolean',
            'accounting_exported' => 'boolean',
            'create_date' => 'immutable_datetime',
            'cancellation_quantity' => 'integer',
            'action_date' => 'immutable_datetime',
            'retry_count' => 'integer',
            'is_shipping_refund' => 'boolean',
            'is_additional_refund' => 'boolean',
            'is_channel_initiated' => 'boolean',
            'fk_refund_header_id' => 'integer',
            'refunded_unit' => 'integer',
            'internal' => 'boolean',
            'ignored_validation' => 'boolean',
            'header_actioned' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function domainClass(): string
    {
        return LinnworksOrderRefundDTO::class;
    }
}
