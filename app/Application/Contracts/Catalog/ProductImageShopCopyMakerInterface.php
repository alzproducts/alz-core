<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\ProductImageShopCopyDTO;
use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use App\Domain\Exceptions\ValidationFailedException;

interface ProductImageShopCopyMakerInterface
{
    /**
     * Returns a master that already meets the settings byte for byte.
     *
     * @param string $master The bytes of a master file known to decode completely
     *
     * @throws ValidationFailedException When the master is not an image, or no quality makes the copy small enough
     */
    public function make(string $master, ImageOutputSettings $settings): ProductImageShopCopyDTO;
}
