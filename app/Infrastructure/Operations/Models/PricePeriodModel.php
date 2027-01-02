<?php

declare(strict_types=1);

namespace App\Infrastructure\Operations\Models;

use App\Domain\Operations\ValueObjects\PriceSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string $sku
 * @property float $base_price_gross
 * @property float|null $sale_price_gross
 * @property float $effective_price_gross
 * @property bool $price_has_tax
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property CarbonImmutable $created_at
 */
final class PricePeriodModel extends Model
{
    use HasUuids;

    protected $table = 'operations.price_periods';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'sku',
        'base_price_gross',
        'sale_price_gross',
        'effective_price_gross',
        'price_has_tax',
        'effective_from',
        'effective_to',
    ];

    public static function fromSnapshot(PriceSnapshot $snapshot, ?CarbonImmutable $effectiveTo): self
    {
        $model = new self();
        $model->sku = $snapshot->sku->value;
        $model->base_price_gross = $snapshot->basePriceGross;
        $model->sale_price_gross = $snapshot->salePriceGross;
        $model->effective_price_gross = $snapshot->effectivePriceGross;
        $model->price_has_tax = $snapshot->priceHasTax;
        $model->effective_from = CarbonImmutable::instance($snapshot->changedAt);
        $model->effective_to = $effectiveTo;

        return $model;
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'base_price_gross' => 'float',
            'sale_price_gross' => 'float',
            'effective_price_gross' => 'float',
            'price_has_tax' => 'boolean',
            'effective_from' => 'immutable_datetime',
            'effective_to' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
