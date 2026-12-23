<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Domain\ValueObjects\Uuid;

final readonly class AddProductImageMasterCommand
{
    public function __construct(
        public Uuid $id,
        public Uuid $imageId,
        public int $version,
        public string $storageKey,
        public int $width,
        public int $height,
        public int $fileSize,
        public ProductImageMasterFormat $format,
        public ProductImageMasterSource $source,
    ) {}
}
