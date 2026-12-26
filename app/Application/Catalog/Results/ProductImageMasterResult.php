<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\Enums\ProductImageQualityTier;

final readonly class ProductImageMasterResult
{
    /**
     * @param int $width Pixels
     * @param int $height Pixels
     */
    public function __construct(
        public ProductImageQualityTier $qualityTier,
        public int $width,
        public int $height,
        public ProductImageMasterSource $source,
    ) {}
}
