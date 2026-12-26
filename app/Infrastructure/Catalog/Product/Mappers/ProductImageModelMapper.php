<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;

final class ProductImageModelMapper
{
    /**
     * @return array{shopwired_url: string, position: int}
     */
    public static function toModelAttributes(ProductImage $image): array
    {
        return [
            'shopwired_url' => $image->url,
            'position' => $image->sortOrder,
        ];
    }
}
