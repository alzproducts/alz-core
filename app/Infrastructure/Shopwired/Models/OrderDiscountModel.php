<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Order\ValueObjects\OrderDiscount;
use App\Infrastructure\Concerns\AutoDomainMappingTrait;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $order_id
 * @property int $order_external_id
 * @property string $name
 * @property float $value
 * @property string|null $type
 * @property string|null $code
 * @property int|null $voucher_id
 * @property int|null $offer_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<OrderDiscount>
 */
final class OrderDiscountModel extends Model implements EloquentDomainMappableInterface
{
    use AutoDomainMappingTrait;
    use HasUuids;

    protected $table = 'shopwired.order_discounts';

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
            'value' => 'float',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderModel, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderModel::class, 'order_id', 'id');
    }

    protected function domainClass(): string
    {
        return OrderDiscount::class;
    }

    public function toDomain(): OrderDiscount
    {
        return new OrderDiscount(
            name: $this->name,
            value: $this->value,
            type: $this->type,
            code: $this->code,
            voucherId: $this->voucher_id,
            offerId: $this->offer_id,
        );
    }
}
