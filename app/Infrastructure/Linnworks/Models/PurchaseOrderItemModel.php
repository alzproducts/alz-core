<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Domain\Linnworks\ValueObjects\PurchaseOrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $linnworks_purchase_id
 * @property string $linnworks_purchase_item_id
 * @property string $fk_stock_item_id
 * @property int $quantity
 * @property int $delivered
 * @property int $pack_quantity
 * @property int $pack_size
 * @property float $cost
 * @property float $tax
 * @property float|null $tax_rate
 * @property int $sort_order
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class PurchaseOrderItemModel extends Model
{
    use HasUuids;

    protected $table = 'linnworks.purchase_order_items';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'delivered' => 'integer',
            'pack_quantity' => 'integer',
            'pack_size' => 'integer',
            'cost' => 'float',
            'tax' => 'float',
            'tax_rate' => 'float',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrderModel, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(
            PurchaseOrderModel::class,
            'linnworks_purchase_id',
            'linnworks_purchase_id',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function attributesFromDomain(PurchaseOrderItem $item): array
    {
        $now = CarbonImmutable::now();

        return [
            'linnworks_purchase_item_id' => $item->pkPurchaseItemId->value,
            'fk_stock_item_id' => $item->fkStockItemId->value,
            'quantity' => $item->quantity,
            'delivered' => $item->delivered,
            'pack_quantity' => $item->packQuantity,
            'pack_size' => $item->packSize,
            'cost' => $item->cost,
            'tax' => $item->tax,
            'tax_rate' => $item->taxRate?->percentage,
            'sort_order' => $item->sortOrder,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
