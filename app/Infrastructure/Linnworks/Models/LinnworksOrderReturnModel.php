<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Infrastructure\Concerns\AutoDomainMappingTrait;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent model for linnworks.order_returns, every row and column of Linnworks' [Order].[OrderReturn].
 *
 * @property string $id Internal UUID
 * @property int $pk_return_id
 * @property string $row_type
 * @property string $return_reference
 * @property string $fk_order_id
 * @property string|null $fk_order_item_row_id
 * @property string|null $channel_reason
 * @property string|null $channel_reason_sec
 * @property string $reason
 * @property string $category
 * @property int $return_qty
 * @property string|null $fk_return_location_id
 * @property bool $scrapped
 * @property int|null $scrap_qty
 * @property CarbonImmutable $last_date
 * @property string|null $fk_new_order_id
 * @property string|null $fk_new_order_item_row_id
 * @property string|null $fk_new_stock_item_id
 * @property int|null $new_qty
 * @property float|null $pending_refund_amount
 * @property float|null $additional_cost
 * @property string|null $fk_refund_row_id
 * @property CarbonImmutable $return_date
 * @property bool $b_logical_delete
 * @property int|null $fk_order_item_batch_id
 * @property int $rma_header_id
 * @property int $status_header
 * @property string|null $status_tag
 * @property bool $actioned
 * @property CarbonImmutable|null $actioned_date
 * @property string|null $despatch_location_id
 * @property int|null $batch_inventory_id
 * @property string|null $last_state
 * @property string|null $binrack_override
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<LinnworksOrderReturnDTO>
 */
final class LinnworksOrderReturnModel extends Model implements EloquentDomainMappableInterface
{
    use AutoDomainMappingTrait;
    use HasUuids;

    protected $table = 'linnworks.order_returns';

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
            'pk_return_id' => 'integer',
            'return_qty' => 'integer',
            'scrapped' => 'boolean',
            'scrap_qty' => 'integer',
            'last_date' => 'immutable_datetime',
            'new_qty' => 'integer',
            'pending_refund_amount' => 'float',
            'additional_cost' => 'float',
            'return_date' => 'immutable_datetime',
            'b_logical_delete' => 'boolean',
            'fk_order_item_batch_id' => 'integer',
            'rma_header_id' => 'integer',
            'status_header' => 'integer',
            'actioned' => 'boolean',
            'actioned_date' => 'immutable_datetime',
            'batch_inventory_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function domainClass(): string
    {
        return LinnworksOrderReturnDTO::class;
    }
}
