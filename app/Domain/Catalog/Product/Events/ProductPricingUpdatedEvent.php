<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Events;

use App\Domain\Catalog\Product\ValueObjects\SaleSubmissionContext;
use App\Domain\Catalog\Product\ValueObjects\SkuPriceChange;
use App\Domain\ValueObjects\IntId;

final readonly class ProductPricingUpdatedEvent
{
    /**
     * @param list<SkuPriceChange> $priceChanges
     */
    public function __construct(
        public IntId $productId,
        public array $priceChanges,
        public ?SaleSubmissionContext $saleSubmissionContext = null,
    ) {}
}
