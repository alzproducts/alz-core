<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

final readonly class UploadProductImageCommand
{
    /**
     * @param Uuid|null $replacesImageId Null adds a new image
     * @param string $contents The file's exact bytes
     * @param string|null $altText Null keeps the replaced image's
     */
    public function __construct(
        public IntId $productId,
        public ?Uuid $replacesImageId,
        public string $contents,
        public ?string $altText,
    ) {}
}
