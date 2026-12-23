<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;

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
        ];
    }
}
