<?php

declare(strict_types=1);

namespace App\Application\Notifications\DTOs;

use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleSubmissionContext;
use App\Domain\Catalog\Product\ValueObjects\SkuPriceChange;
use App\Domain\ValueObjects\IntId;

final readonly class PriceUpdateAlertDataDTO
{
    /**
     * @param list<SkuPriceChange> $priceChanges
     */
    public function __construct(
        public IntId $productId,
        public array $priceChanges,
        public ?string $productTitle = null,
        public ?string $productUrl = null,
        public ?SaleSettings $saleSettings = null,
        public ?SaleSubmissionContext $saleSubmissionContext = null,
    ) {}
}
