<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property int $order_external_id
 * @property int $external_id
 * @property string|null $variation_hash
 * @property string|null $sku_override
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class OrderProductExtraDataModel extends Model
{
    use HasUuids;

    protected $table = 'shopwired.order_product_extra_data';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderModel, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderModel::class, 'order_external_id', 'external_id');
    }
}
