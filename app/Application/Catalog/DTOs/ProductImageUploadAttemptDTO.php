<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use DateTimeImmutable;

/**
 * An add call that ShopWired may or may not have carried out.
 */
final readonly class ProductImageUploadAttemptDTO
{
    /**
     * @param list<int> $knownShopwiredImageIds The images the product had before the call
     */
    public function __construct(
        public ProductImageShopCopyVersionDTO $shopCopy,
        public array $knownShopwiredImageIds,
        public DateTimeImmutable $attemptedAt,
    ) {}
}
