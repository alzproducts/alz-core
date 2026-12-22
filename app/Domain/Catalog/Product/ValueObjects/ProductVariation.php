<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Resolvers\VariationPriceResolver;
use App\Domain\Inventory\ValueObjects\Weight;
use Webmozart\Assert\Assert;

final readonly class ProductVariation
{
    public ?string $sku;

    /**
     * @param list<ProductVariationOption> $options
     */
    public function __construct(
        public int $id,
        public int $productExternalId,
        ?string $sku,
        public ?float $priceOverride,
        public ?float $costPrice,
        public ?float $salePrice,
        public int $stock,
        public ?Weight $weight,
        public ?Gtin $gtin,
        public ?string $mpn,
        public ?int $imageIndex,
        public array $options = [],
    ) {
        Assert::greaterThan($id, 0, 'Variation ID must be positive');
        Assert::greaterThan($productExternalId, 0, 'Product external ID must be positive');
        Assert::nullOrGreaterThanEq($priceOverride, 0, 'Price cannot be negative');

        $this->sku = $sku !== null && \mb_trim($sku) !== '' ? \mb_trim($sku) : null;
    }

    public function sku(): ?string
    {
        return $this->sku;
    }

    public function priceOverride(): ?float
    {
        return $this->priceOverride;
    }

    public function costPrice(): ?float
    {
        return $this->costPrice;
    }

    public function salePrice(): ?float
    {
        return $this->salePrice;
    }

    public function weight(): ?Weight
    {
        return $this->weight;
    }

    public function isSaleActive(float $parentPrice, ?float $parentSalePrice): bool
    {
        return (new VariationPriceResolver())
            ->resolve($this, $parentPrice, parentCostPrice: null, parentSalePrice: $parentSalePrice)
            ->isOnSale();
    }

    /**
     * @param list<self> $variations
     */
    public static function anyOnSale(array $variations, float $parentPrice, ?float $parentSalePrice): bool
    {
        return \array_any($variations, static fn(self $v): bool => $v->isSaleActive($parentPrice, $parentSalePrice));
    }

    /**
     * @param list<self> $variations
     * @return list<Sku>
     */
    public static function onSaleSkus(array $variations, float $parentPrice, ?float $parentSalePrice): array
    {
        $skus = [];

        foreach ($variations as $variation) {
            if ($variation->sku !== null && $variation->sku !== '' && $variation->isSaleActive($parentPrice, $parentSalePrice)) {
                $skus[] = Sku::fromTrusted($variation->sku);
            }
        }

        return $skus;
    }

    public function isInStock(): bool
    {
        return $this->stock > 0;
    }

    public function getStockLevel(): int
    {
        return $this->stock;
    }

    public function optionsDisplayString(): string
    {
        return \implode(', ', \array_map(
            static fn(ProductVariationOption $opt): string => $opt->toDisplayString(),
            $this->options,
        ));
    }

    public function optionValuesString(): string
    {
        return \implode(' ', \array_map(
            static fn(ProductVariationOption $opt): string => $opt->valueName,
            $this->options,
        ));
    }
}
