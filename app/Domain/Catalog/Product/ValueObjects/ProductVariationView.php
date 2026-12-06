<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\TaxType;
use DateTimeImmutable;

final readonly class ProductVariationView
{
    public IntId $id;

    public ?Sku $sku;

    public ?Gtin $gtin;

    public Money $price;

    public ?Money $costPrice;

    public ?Money $salePrice;

    public ?Money $rrp;

    public Money $effectivePrice;

    public ?Weight $weight;

    public bool $canEditCostPrice;

    public Stock $stockLevel;

    public ?Money $stockValue;

    /**
     * @param list<ProductVariationOption> $options
     * @param list<ProductSupplier>|null $suppliers
     */
    public function __construct(
        int $externalId,
        ?string $sku,
        ?string $gtin,
        float $price,
        ?float $costPrice,
        ?float $salePrice,
        ?float $rrp,
        float $effectivePrice,
        public bool $isOnSale,
        public ?float $profitMarginPercent,
        int $availableStock,
        int $physicalStock,
        ?float $weight,
        bool $vatExclusive,
        public ?string $mpn,
        public ?int $imageIndex,
        public array $options,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?ProductSupplier $defaultSupplier = null,
        public ?array $suppliers = null,
        public bool $isComposite = false,
        public ?ProductInventory $inventory = null,
        public ?Popularity $popularity = null,
        ?float $stockValue = null,
    ) {
        $taxType = $vatExclusive ? TaxType::ZeroRated : TaxType::Inclusive;
        $this->id = IntId::from($externalId);
        $this->sku = $sku !== null && \mb_trim($sku) !== '' ? Sku::fromTrusted(\mb_trim($sku)) : null;
        $this->gtin = $gtin !== null ? Gtin::fromTrusted($gtin) : null;
        $this->price = Money::fromTaxType($price, $taxType);
        $this->costPrice = Money::nonZeroOrNull($costPrice, TaxType::Exclusive);
        $this->salePrice = Money::nonZeroOrNull($salePrice, $taxType);
        $this->rrp = Money::nonZeroOrNull($rrp, $taxType);
        $this->effectivePrice = Money::fromTaxType($effectivePrice, $taxType);
        $this->weight = $weight !== null ? Weight::kilogram($weight) : null;
        $this->canEditCostPrice = ! $isComposite && $defaultSupplier !== null;
        $this->stockLevel = new Stock($availableStock, $physicalStock);
        $this->stockValue = Money::nonZeroOrNull($stockValue, TaxType::Exclusive);
    }

    /**
     * @param list<self> $variations
     */
    public static function commonDefaultSupplier(array $variations): ?ProductSupplier
    {
        $nonComposite = \array_values(\array_filter(
            $variations,
            static fn(self $v): bool => ! $v->isComposite,
        ));

        if ($nonComposite === [] || $nonComposite[0]->defaultSupplier === null) {
            return null;
        }

        $first = $nonComposite[0]->defaultSupplier;

        return \array_all(
            $nonComposite,
            static fn(self $v): bool => $v->defaultSupplier?->supplierName === $first->supplierName,
        ) ? $first : null;
    }

    /**
     * @param list<self> $variations
     */
    public static function commonCostPrice(array $variations): ?Money
    {
        return self::commonByField($variations, static fn(self $v): ?Money => $v->costPrice);
    }

    /**
     * @param list<self> $variations
     */
    public static function commonPrice(array $variations): ?Money
    {
        return self::commonByField($variations, static fn(self $v): Money => $v->price);
    }

    /**
     * @param list<self> $variations
     */
    public static function commonEffectivePrice(array $variations): ?Money
    {
        return self::commonByField($variations, static fn(self $v): Money => $v->effectivePrice);
    }

    /**
     * @param list<self> $variations
     */
    public static function minPrice(array $variations): ?Money
    {
        return self::minByField($variations, static fn(self $v): Money => $v->price);
    }

    /**
     * @param list<self> $variations
     */
    public static function minEffectivePrice(array $variations): ?Money
    {
        return self::minByField($variations, static fn(self $v): Money => $v->effectivePrice);
    }

    /**
     * @param list<self> $variations
     * @param callable(self): ?Money $extractor
     */
    private static function commonByField(array $variations, callable $extractor): ?Money
    {
        if ($variations === []) {
            return null;
        }

        $first = $extractor($variations[0]);
        if ($first === null) {
            return null;
        }

        foreach ($variations as $variation) {
            $value = $extractor($variation);
            if ($value === null || ! $value->amountEquals($first)) {
                return null;
            }
        }

        return $first;
    }

    /**
     * @param list<self> $variations
     * @param callable(self): Money $extractor
     */
    private static function minByField(array $variations, callable $extractor): ?Money
    {
        if ($variations === []) {
            return null;
        }

        return \array_reduce(
            $variations,
            static function (Money $min, self $v) use ($extractor): Money {
                $value = $extractor($v);

                return $value->toGross() < $min->toGross() ? $value : $min;
            },
            $extractor($variations[0]),
        );
    }
}
