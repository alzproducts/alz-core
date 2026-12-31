<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;

/**
 * An image that its product lists in ShopWired, with what its file should look like.
 */
final readonly class LiveProductImageDTO
{
    /**
     * @param array{int, int}|null $recordedSize Width and height in pixels, null when alz-core did not see this file being made
     * @param int|null $lastFileSize Bytes at the last health check, null when this file was not checked before
     */
    public function __construct(
        public IntId $productId,
        public ProductImage $image,
        public ?array $recordedSize,
        public ?int $lastFileSize,
    ) {}
}
