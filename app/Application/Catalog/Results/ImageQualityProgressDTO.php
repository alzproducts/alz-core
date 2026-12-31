<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

/**
 * Counts the images of every active product, whatever the report is filtered by.
 */
final readonly class ImageQualityProgressDTO
{
    public function __construct(
        public int $images,
        public int $imagesWithUploadedMaster,
        public int $imagesWithSmallSide,
    ) {}
}
