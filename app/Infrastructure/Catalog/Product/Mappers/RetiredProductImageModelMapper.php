<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Domain\ValueObjects\IntId;

final class RetiredProductImageModelMapper
{
    /**
     * @return array{product_external_id: int, shopwired_image_id: int}
     */
    public static function toModelAttributes(IntId $productId, int $shopwiredImageId): array
    {
        return [
            'product_external_id' => $productId->value,
            'shopwired_image_id' => $shopwiredImageId,
        ];
    }
}
