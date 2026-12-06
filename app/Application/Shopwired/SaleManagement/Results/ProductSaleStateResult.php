<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\Results;

use App\Domain\ValueObjects\IntId;

final readonly class ProductSaleStateResult
{
    public function __construct(
        public IntId $productId,
        public bool $shouldBeOnSale,
        public bool $needsAddToSale,
        public bool $needsRemoveFromSale,
    ) {}

    public function needsCorrection(): bool
    {
        return $this->needsAddToSale || $this->needsRemoveFromSale;
    }
}
