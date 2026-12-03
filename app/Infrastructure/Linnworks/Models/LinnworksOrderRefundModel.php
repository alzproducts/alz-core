<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Linnworks\Mappers\OrderRefundMapper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent model for linnworks.order_refunds, every row of Linnworks' [Order_Refund].
 *
 * @property string $id Internal UUID
 * @property string $linnworks_refund_row_id Linnworks pkRefundRowId
 * @property int $linnworks_refund_header_id Linnworks fkRefundHeaderId
 * @property string $linnworks_order_id
 * @property string|null $order_item_row_id Linnworks [OrderItem].rowid
 * @property string|null $order_item_return_id Linnworks fkOrderItemReturnId
 * @property string $amount
 * @property CarbonImmutable $create_date
 * @property CarbonImmutable|null $action_date
 * @property int $refund_status
 * @property int $cancellation_quantity
 * @property bool $is_shipping_refund
 * @property bool $is_additional_refund
 * @property bool $is_actioned
 * @property bool $is_header_actioned
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<LinnworksOrderRefundDTO>
 */
final class LinnworksOrderRefundModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'linnworks.order_refunds';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'linnworks_refund_header_id' => 'integer',
            'create_date' => 'immutable_datetime',
            'action_date' => 'immutable_datetime',
            'refund_status' => 'integer',
            'cancellation_quantity' => 'integer',
            'is_shipping_refund' => 'boolean',
            'is_additional_refund' => 'boolean',
            'is_actioned' => 'boolean',
            'is_header_actioned' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): LinnworksOrderRefundDTO
    {
        return OrderRefundMapper::fromModel($this);
    }

    /**
     * @param LinnworksOrderRefundDTO $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        return OrderRefundMapper::toModelAttributes($entity);
    }
}
