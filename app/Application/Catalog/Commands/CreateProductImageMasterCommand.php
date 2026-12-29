<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

final readonly class CreateProductImageMasterCommand
{
    /**
     * @param Uuid   $imageId  An existing image record, or a new UUID to create one with
     * @param string $contents The file's exact bytes
     * @param string|null $altText For the shop image, null to keep the one it has
     */
    public function __construct(
        public Uuid $imageId,
        public IntId $productId,
        public string $contents,
        public ProductImageMasterSource $source,
        public ?string $altText = null,
    ) {}
}
