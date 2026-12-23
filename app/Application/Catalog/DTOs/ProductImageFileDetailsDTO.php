<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Application\Catalog\Enums\ProductImageMasterFormat;

final readonly class ProductImageFileDetailsDTO
{
    /**
     * @param int $width  Pixels as stored in the file, before any EXIF rotation
     * @param int $height Pixels as stored in the file, before any EXIF rotation
     * @param int $fileSize Bytes
     */
    public function __construct(
        public ProductImageMasterFormat $format,
        public int $width,
        public int $height,
        public int $fileSize,
    ) {}
}
