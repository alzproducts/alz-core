<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

final readonly class ProductImageShopCopyVersionDTO
{
    /**
     * @param int $width Pixels
     * @param int $height Pixels
     */
    public function __construct(
        public int $masterVersion,
        public int $settingsVersion,
        public int $width,
        public int $height,
    ) {}
}
