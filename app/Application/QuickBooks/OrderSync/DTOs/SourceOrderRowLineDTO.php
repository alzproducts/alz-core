<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

final readonly class SourceOrderRowLineDTO
{
    public function __construct(
        public string $sku,
        public string $title,
        public int $quantity,
        public string $unitPrice,
        public string $unitPriceVat,
        public ?string $vatRate,
    ) {}
}
