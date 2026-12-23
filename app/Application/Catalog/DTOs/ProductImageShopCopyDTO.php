<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

final readonly class ProductImageShopCopyDTO
{
    /**
     * @param string $contents The JPEG file's bytes
     * @param int $width Pixels
     * @param int $height Pixels
     */
    public function __construct(
        public string $contents,
        public int $width,
        public int $height,
    ) {}

    public function fileSize(): int
    {
        return \mb_strlen($this->contents, '8bit');
    }
}
