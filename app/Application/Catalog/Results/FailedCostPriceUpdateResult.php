<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\Guid;

final readonly class FailedCostPriceUpdateResult
{
    public function __construct(
        public Sku $sku,
        public string $error,
        public ?Guid $stockItemId = null,
    ) {}
}
