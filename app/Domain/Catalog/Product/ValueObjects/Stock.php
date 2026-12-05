<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

final readonly class Stock
{
    public int $availableStock;

    public int $physicalStock;

    public function __construct(int $availableStock, int $physicalStock)
    {
        $this->availableStock = \max(0, $availableStock);
        $this->physicalStock = \max(0, $physicalStock);
    }

    /**
     * @param list<ProductVariationView>|null $variations
     */
    public static function fromParentAndVariants(
        int $parentAvailable,
        int $parentPhysical,
        ?array $variations,
    ): self {
        if ($variations === null || $variations === []) {
            return new self($parentAvailable, $parentPhysical);
        }

        $available = 0;
        $physical = 0;
        foreach ($variations as $variation) {
            $available += $variation->stockLevel->availableStock;
            $physical += $variation->stockLevel->physicalStock;
        }

        return new self($available, $physical);
    }
}
