<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $product_external_id
 * @property string $sale_reason
 * @property string|null $sale_comments
 * @property CarbonImmutable|null $sale_start_date
 * @property CarbonImmutable|null $sale_end_date
 * @property int|null $sale_ends_stock
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<SaleSettings>
 */
final class ProductSaleSettingsModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    // intentional: a sale's row is saved before its price is sent, so a row this new on a product not on sale can be a sale that is starting.
    private const int STARTING_SALE_HOURS = 24;

    protected $table = 'shopwired.product_sale_settings';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'product_external_id' => 'integer',
            'sale_ends_stock' => 'integer',
            'sale_start_date' => 'immutable_date',
            'sale_end_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public static function startingSaleCutoff(): CarbonImmutable
    {
        return CarbonImmutable::now()->subHours(self::STARTING_SALE_HOURS);
    }

    public function toDomain(): SaleSettings
    {
        return new SaleSettings(
            saleReason: $this->sale_reason,
            saleComments: $this->sale_comments !== '' ? $this->sale_comments : null,
            saleStartDate: $this->sale_start_date?->toDateTimeImmutable(),
            saleEndDate: $this->sale_end_date?->toDateTimeImmutable(),
            saleEndsStock: $this->sale_ends_stock,
        );
    }

    /**
     * @param SaleSettings $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        return [
            'sale_reason' => $entity->saleReason,
            'sale_comments' => $entity->saleComments,
            'sale_start_date' => $entity->saleStartDate?->format('Y-m-d'),
            'sale_end_date' => $entity->saleEndDate?->format('Y-m-d'),
            'sale_ends_stock' => $entity->saleEndsStock,
        ];
    }
}
