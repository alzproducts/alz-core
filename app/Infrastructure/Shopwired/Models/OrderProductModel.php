<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Catalog\Order\ValueObjects\ProductVariation;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use JsonException;
use Override;

/**
 * @property string $id
 * @property string $order_id
 * @property int $order_external_id
 * @property int|null $external_id
 * @property string $title
 * @property string $sku
 * @property float $price
 * @property float $price_vat
 * @property float $total
 * @property float $total_vat
 * @property float $original_price
 * @property float|null $cost_price
 * @property int $quantity
 * @property float|null $vat_rate
 * @property string|null $comments
 * @property array<int, array{name: string, value: string}>|null $variation
 * @property array<string, mixed>|null $custom_fields
 * @property bool $is_preorder
 * @property CarbonImmutable|null $preorder_date
 * @property string|null $variation_hash
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<OrderProduct>
 */
final class OrderProductModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    public const string RESOLVED_VIEW = 'shopwired.order_products_resolved';

    protected $table = 'shopwired.order_products';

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
            'price' => 'float',
            'price_vat' => 'float',
            'total' => 'float',
            'total_vat' => 'float',
            'original_price' => 'float',
            'cost_price' => 'float',
            'vat_rate' => 'float',
            'variation' => 'array',
            'custom_fields' => 'array',
            'is_preorder' => 'boolean',
            'preorder_date' => 'immutable_date',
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

    public static function computeLineItemHash(self $product): string
    {
        $variation = $product->variation ?? [];
        \usort($variation, static fn(array $a, array $b): int => $a['name'] <=> $b['name']);

        try {
            $payload = \json_encode([
                'price' => $product->price,
                'totalVat' => $product->total_vat,
                'quantity' => $product->quantity,
                'comments' => $product->comments ?? '',
                'variation' => $variation,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Line item data cannot be JSON-encoded for hashing', previous: $e);
        }

        return \mb_substr(\hash('sha256', $payload), 0, 32);
    }

    public function toDomain(): OrderProduct
    {
        return new OrderProduct(
            productId: $this->external_id,
            orderExternalId: $this->order_external_id,
            title: $this->title,
            sku: $this->sku,
            price: $this->price,
            priceVat: $this->price_vat,
            total: $this->total,
            totalVat: $this->total_vat,
            originalPrice: $this->original_price,
            costPrice: $this->cost_price,
            quantity: $this->quantity,
            vatRate: $this->vat_rate,
            comments: $this->comments ?? '',
            isPreorder: $this->is_preorder,
            preorderDate: $this->preorder_date?->toDateTimeImmutable(),
            variation: $this->buildVariations(),
            customFields: $this->buildCustomFields(),
        );
    }

    /**
     * @param OrderProduct $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        $variationArrays = \array_map(
            static fn(ProductVariation $v): array => $v->toArray(),
            $entity->variation,
        );

        $attributes = [
            'order_external_id' => $entity->orderExternalId,
            'external_id' => $entity->productId,
            'title' => $entity->title,
            'sku' => $entity->sku,
            'price' => $entity->price,
            'price_vat' => $entity->priceVat,
            'total' => $entity->total,
            'total_vat' => $entity->totalVat,
            'original_price' => $entity->originalPrice,
            'cost_price' => $entity->costPrice,
            'quantity' => $entity->quantity,
            'vat_rate' => $entity->vatRate,
            'comments' => $entity->comments,
            'is_preorder' => $entity->isPreorder,
            'preorder_date' => $entity->preorderDate,
            'variation' => $variationArrays,
            'custom_fields' => $entity->customFields,
        ];

        $attributes['variation_hash'] = self::computeLineItemHash(new self($attributes));

        return $attributes;
    }

    /**
     * @return array<int, ProductVariation>
     */
    private function buildVariations(): array
    {
        if ($this->variation === null) {
            return [];
        }

        return \array_map(
            static fn(array $v): ProductVariation => ProductVariation::fromArray($v),
            $this->variation,
        );
    }

    /**
     * @return list<array{name: string, value: string}>
     */
    private function buildCustomFields(): array
    {
        if ($this->custom_fields === null) {
            return [];
        }

        $result = [];
        foreach ($this->custom_fields as $name => $value) {
            $result[] = [
                'name' => $name,
                'value' => \is_scalar($value) ? (string) $value : '',
            ];
        }

        return $result;
    }
}
