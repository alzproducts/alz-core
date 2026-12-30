<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Domain\ValueObjects\Uuid;

final readonly class AddProductImageMasterCommand
{
    /**
     * @param string|null $altText For the shop image once this master is live, null to keep the one it has
     */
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
        public ?string $altText = null,
    ) {}
}
