<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Application\Catalog\DTOs\ProductImageRemovalDTO;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Models\ProductImageRemovalModel;

final class ProductImageRemovalModelMapper
{
    /**
     * @return array{shopwired_image_ids: list<int>, variation_image_ids: array<int, int>}
     */
    public static function toStartedAttributes(ProductImageRemovalDTO $removal): array
    {
        return [
            'shopwired_image_ids' => $removal->shopwiredImageIds,
            'variation_image_ids' => $removal->variationImageIds,
        ];
    }

    /**
     * @param ProductImageRemovalModel $model With its image loaded
     */
    public static function toDto(ProductImageRemovalModel $model): ProductImageRemovalDTO
    {
        return new ProductImageRemovalDTO(
            imageId: new Uuid($model->product_image_id),
            productId: IntId::from($model->image->product_external_id),
            shopwiredImageIds: $model->shopwired_image_ids ?? [],
            variationImageIds: $model->variation_image_ids ?? [],
        );
    }
}
