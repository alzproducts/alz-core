<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Linnworks\Mappers\OrderReturnMapper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent model for linnworks.order_returns, every row of Linnworks' [OrderReturn].
 *
 * @property string $id Internal UUID
 * @property int $linnworks_return_id Linnworks pkReturnId
 * @property string $linnworks_order_id
 * @property string|null $order_item_row_id Linnworks [OrderItem].rowid
 * @property int $return_quantity
 * @property bool $is_scrapped
 * @property int $scrap_quantity
 * @property int $exchange_quantity Linnworks NewQty
 * @property string|null $exchange_linnworks_order_id Linnworks fkNewOrderId
 * @property string|null $linnworks_refund_row_id Linnworks fkRefundRowId
 * @property bool $is_actioned
 * @property CarbonImmutable|null $actioned_date
 * @property CarbonImmutable $return_date
 * @property CarbonImmutable|null $last_date
 * @property bool $is_logically_deleted Linnworks bLogicalDelete
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<LinnworksOrderReturnDTO>
 */
final class LinnworksOrderReturnModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'linnworks.order_returns';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'linnworks_return_id' => 'integer',
            'return_quantity' => 'integer',
            'is_scrapped' => 'boolean',
            'scrap_quantity' => 'integer',
            'exchange_quantity' => 'integer',
            'is_actioned' => 'boolean',
            'actioned_date' => 'immutable_datetime',
            'return_date' => 'immutable_datetime',
            'last_date' => 'immutable_datetime',
            'is_logically_deleted' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): LinnworksOrderReturnDTO
    {
        return OrderReturnMapper::fromModel($this);
    }

    /**
     * @param LinnworksOrderReturnDTO $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        return OrderReturnMapper::toModelAttributes($entity);
    }
}
