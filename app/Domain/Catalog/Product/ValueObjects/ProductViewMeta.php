<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

final readonly class ProductViewMeta
{
    public bool $canEditCostPrice;

    /**
     * @param list<ProductVariationView>|null $variations
     */
    public function __construct(?array $variations, ?ProductSupplier $defaultSupplier, ?bool $isComposite = null)
    {
        $this->canEditCostPrice = self::resolveCanEditCostPrice($variations, $defaultSupplier, $isComposite);
    }

    /**
     * @return array{can_edit_cost_price: bool}
     */
    public function toArray(): array
    {
        return [
            'can_edit_cost_price' => $this->canEditCostPrice,
        ];
    }

    /**
     * @param list<ProductVariationView>|null $variations
     */
    private static function resolveCanEditCostPrice(
        ?array $variations,
        ?ProductSupplier $defaultSupplier,
        ?bool $isComposite,
    ): bool {
        if ($isComposite === true) {
            return false;
        }

        if ($variations === null || $variations === []) {
            return $defaultSupplier !== null;
        }

        return ProductVariationView::commonDefaultSupplier($variations) !== null;
    }
}
