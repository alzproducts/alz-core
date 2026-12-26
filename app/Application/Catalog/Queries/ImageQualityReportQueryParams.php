<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Application\Catalog\Enums\ProductImageQualityTier;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;

final readonly class ImageQualityReportQueryParams
{
    /**
     * @param ProductImageQualityTier|null $lowestTier Null for products of every tier, those without a master included
     */
    public function __construct(
        public PageRequest $pagination,
        public ?ProductImageQualityTier $lowestTier = null,
    ) {}
}
