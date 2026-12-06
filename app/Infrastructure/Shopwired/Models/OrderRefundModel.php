<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Infrastructure\Concerns\AutoDomainMappingTrait;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * @property string $id
 * @property string $order_id
 * @property int $order_external_id
 * @property int $external_id
 * @property string $name
 * @property float $value
 * @property CarbonImmutable|null $created_at_shopwired
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<OrderRefund>
 */
final class OrderRefundModel extends Model implements EloquentDomainMappableInterface
{
    use AutoDomainMappingTrait;
    use HasUuids;

    protected $table = 'shopwired.order_refunds';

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
            'external_id' => 'integer',
            'order_external_id' => 'integer',
            'created_at_shopwired' => 'immutable_datetime',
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
        return OrderRefund::class;
    }

    public function toDomain(): OrderRefund
    {
        return new OrderRefund(
            externalId: $this->external_id,
            name: $this->name,
            value: $this->value,
            createdAt: $this->created_at_shopwired ?? new DateTimeImmutable(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        /** @var OrderRefund $entity */
        return [
            'external_id' => $entity->externalId,
            'name' => $entity->name,
            'value' => $entity->value,
            'created_at_shopwired' => $entity->createdAt,
        ];
    }
}
