<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Application\Catalog\Commands\RecordProductImageShopCopyCommand;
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

    /**
     * @return array<string, int|string>
     */
    public static function toShopCopyAttributes(RecordProductImageShopCopyCommand $command): array
    {
        return [
            'shop_copy_key' => $command->storageKey,
            'shop_copy_width' => $command->width,
            'shop_copy_height' => $command->height,
            'shop_copy_file_size' => $command->fileSize,
            'shop_copy_settings_version' => $command->settingsVersion,
            'shop_copy_master_version' => $command->masterVersion,
        ];
    }
}
