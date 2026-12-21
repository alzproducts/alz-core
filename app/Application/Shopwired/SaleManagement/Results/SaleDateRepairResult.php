<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\Results;

use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

final readonly class SaleDateRepairResult
{
    public function __construct(
        public IntId $productId,
        public SaleCustomField $field,
        /** null: the settings row has no real date for this field, so it stays truncated */
        public ?DateTimeImmutable $restoredDate,
    ) {}
}
