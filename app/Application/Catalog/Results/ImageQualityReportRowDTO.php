<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\ValueObjects\IntId;

final readonly class ImageQualityReportRowDTO
{
    /**
     * @param string|null $thumbnailUrl The first image in shop order, null when the shop shows none
     * @param ProductImageMasterResult|null $worstMaster Of the lowest tier, the one with the shortest side. Null when no image has a master
     * @param int $imagesNeedingWork Images below the good tier, with a side too small for Google or without an uploaded master
     */
    public function __construct(
        public IntId $productId,
        public string $title,
        public ?string $thumbnailUrl,
        public ?ProductImageMasterResult $worstMaster,
        public int $imagesNeedingWork,
    ) {}
}
