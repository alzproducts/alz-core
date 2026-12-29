<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Application\Catalog\Commands\RecordProductImageShopCopyCommand;
use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageToImportDTO;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Product\Models\ProductImageModel;
use Carbon\CarbonImmutable;

final class ProductImageModelMapper
{
    /**
     * @return array{shopwired_url: string, position: int, alt_text: string|null}
     */
    public static function toModelAttributes(ProductImage $image): array
    {
        return [
            'shopwired_url' => $image->url,
            'position' => $image->sortOrder,
            'alt_text' => $image->description === '' ? null : $image->description,
        ];
    }

    /**
     * @return array<string, CarbonImmutable|int|string|null>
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
            'shop_copy_made_at' => CarbonImmutable::now(),
            // intentional: ShopWired refused an earlier copy, not this one.
            'upload_failure_reason' => null,
        ];
    }

    public static function toShopCopyVersion(ProductImageModel $model): ?ProductImageShopCopyVersionDTO
    {
        if ($model->shop_copy_master_version === null || $model->shop_copy_settings_version === null
            || $model->shop_copy_width === null || $model->shop_copy_height === null) {
            return null;
        }

        return new ProductImageShopCopyVersionDTO(
            masterVersion: $model->shop_copy_master_version,
            settingsVersion: $model->shop_copy_settings_version,
            width: $model->shop_copy_width,
            height: $model->shop_copy_height,
        );
    }

    public static function toImport(ProductImageModel $model): ?ProductImageToImportDTO
    {
        if ($model->shopwired_image_id === null || $model->shopwired_url === null) {
            return null;
        }

        return new ProductImageToImportDTO(
            productId: IntId::from($model->product_external_id),
            image: new ProductImage(
                id: $model->shopwired_image_id,
                url: $model->shopwired_url,
                description: null,
                sortOrder: (int) $model->position,
            ),
        );
    }
}
