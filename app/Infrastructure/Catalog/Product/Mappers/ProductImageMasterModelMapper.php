<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Catalog\DTOs\ProductImageMasterDTO;
use App\Infrastructure\Catalog\Product\Models\ProductImageMasterModel;

final class ProductImageMasterModelMapper
{
    /**
     * @return array<string, mixed>
     */
    public static function toModelAttributes(AddProductImageMasterCommand $command): array
    {
        return [
            'id' => $command->id->value,
            'version' => $command->version,
            'storage_key' => $command->storageKey,
            'width' => $command->width,
            'height' => $command->height,
            'file_size' => $command->fileSize,
            'format' => $command->format,
            'source' => $command->source,
            'alt_text' => $command->altText,
        ];
    }

    public static function toDto(ProductImageMasterModel $model): ProductImageMasterDTO
    {
        return new ProductImageMasterDTO(
            version: $model->version,
            storageKey: $model->storage_key,
        );
    }
}
