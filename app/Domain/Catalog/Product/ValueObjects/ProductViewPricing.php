<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\Money;

final readonly class ProductViewPricing
{
    public function __construct(
        public Money $price,
        public Money $effectivePrice,
        public ?Money $costPrice,
        public ?float $profitMarginPercent,
    ) {}

    /** @param list<ProductVariationView>|null $variations */
    public static function aggregate(MasterPricing $master, ?array $variations): self
    {
        $variations = $variations === [] ? null : $variations;

        $commonEffective = $variations !== null && $master->effectivePrice->isZero()
            ? ProductVariationView::commonEffectivePrice($variations) : null;
        $commonCost = $variations !== null && $master->costPrice === null
            ? ProductVariationView::commonCostPrice($variations) : null;

        $resolvedCost = $commonCost ?? $master->costPrice;

        return new self(
            price: self::resolvePrice($master->price, $variations),
            effectivePrice: $commonEffective ?? self::resolveEffectiveFallback($master->effectivePrice, $variations),
            costPrice: $resolvedCost,
            profitMarginPercent: self::resolveMargin($master, $commonEffective, $commonCost, $resolvedCost),
        );
    }

    private static function resolveMargin(
        MasterPricing $master,
        ?Money $commonEffective,
        ?Money $commonCost,
        ?Money $resolvedCost,
    ): ?float {
        return self::recomputeMargin($commonEffective, $commonCost)
            ?? ($resolvedCost === null ? null : $master->profitMarginPercent);
    }

    /**
     * @param list<ProductVariationView>|null $variations
     */
    public static function hasSingleSellingPrice(Money $price, ?array $variations): bool
    {
        if ($variations === null || $variations === []) {
            return true;
        }

        $reference = $price->isZero() ? $variations[0]->price : $price;

        return \array_all(
            $variations,
            static fn(ProductVariationView $v): bool => $v->price->amountEquals($reference),
        );
    }

    /** @param list<ProductVariationView>|null $variations */
    private static function resolvePrice(Money $masterPrice, ?array $variations): Money
    {
        if ($variations === null || ! $masterPrice->isZero()) {
            return $masterPrice;
        }

        return ProductVariationView::commonPrice($variations)
            ?? ProductVariationView::minPrice($variations)
            ?? $masterPrice;
    }

    /** @param list<ProductVariationView>|null $variations */
    private static function resolveEffectiveFallback(Money $masterEffective, ?array $variations): Money
    {
        if ($variations === null || ! $masterEffective->isZero()) {
            return $masterEffective;
        }

        return ProductVariationView::minEffectivePrice($variations) ?? $masterEffective;
    }

    private static function recomputeMargin(?Money $commonEffective, ?Money $commonCost): ?float
    {
        if ($commonEffective === null || $commonCost === null || $commonEffective->isZero()) {
            return null;
        }

        return \round(($commonEffective->toNet() - $commonCost->toNet()) / $commonEffective->toNet() * 100, 2);
    }
}
