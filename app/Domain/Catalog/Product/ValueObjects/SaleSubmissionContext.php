<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use DateTimeImmutable;

final readonly class SaleSubmissionContext
{
    public function __construct(
        public SaleRemovalReason $removalReason,
        public ?string $saleReason = null,
        public ?DateTimeImmutable $saleEndDate = null,
        public ?int $saleEndsStock = null,
    ) {}

    public static function fromSaleSettings(SaleSettings $settings, SaleRemovalReason $reason): self
    {
        return new self(
            removalReason: $reason,
            saleReason: $settings->saleReason !== '' ? $settings->saleReason : null,
            saleEndDate: $settings->saleEndDate,
            saleEndsStock: $settings->saleEndsStock,
        );
    }
}
