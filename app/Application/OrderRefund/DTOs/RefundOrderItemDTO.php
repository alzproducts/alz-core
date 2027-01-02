<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;

final readonly class RefundOrderItemDTO
{
    public function __construct(
        public Sku $sku,
        public string $title,
        public ?SupportedVatRate $vatRate,
    ) {}
}
