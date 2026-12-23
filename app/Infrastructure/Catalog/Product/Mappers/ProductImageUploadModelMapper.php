<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Models\ProductImageUploadModel;
use Webmozart\Assert\Assert;

final class ProductImageUploadModelMapper
{
    /**
     * @return array<string, mixed>
     */
    public static function toAttemptAttributes(ProductImageUploadAttemptDTO $attempt): array
    {
        return [
            'master_version' => $attempt->shopCopy->masterVersion,
            'settings_version' => $attempt->shopCopy->settingsVersion,
            'width' => $attempt->shopCopy->width,
            'height' => $attempt->shopCopy->height,
            'known_shopwired_image_ids' => $attempt->knownShopwiredImageIds,
            'attempted_at' => $attempt->attemptedAt,
            'shopwired_image_id' => null,
            'replaced_shopwired_image_id' => null,
            'image_layout' => null,
        ];
    }

    /**
     * @return array{shopwired_image_id: int, replaced_shopwired_image_id: int|null, image_layout: array{images: list<array{id: int, url: string, description: string|null, sort_order: int}>, variation_image_ids: array<int, int>}|null}
     */
    public static function toUploadedAttributes(ProductImageUploadDTO $upload): array
    {
        return [
            'shopwired_image_id' => $upload->image->id,
            'replaced_shopwired_image_id' => $upload->replacedImageId,
            'image_layout' => $upload->layout === null ? null : [
                'images' => \array_map(static fn(ProductImage $image): array => $image->toArray(), $upload->layout->images),
                'variation_image_ids' => $upload->layout->variationImageIds,
            ],
        ];
    }

    public static function toAttempt(ProductImageUploadModel $model): ProductImageUploadAttemptDTO
    {
        return new ProductImageUploadAttemptDTO(
            shopCopy: self::shopCopy($model),
            knownShopwiredImageIds: $model->known_shopwired_image_ids,
            attemptedAt: $model->attempted_at,
        );
    }

    /**
     * @param ProductImageUploadModel $model One whose new ShopWired ID is saved, with its image loaded
     */
    public static function toUpload(ProductImageUploadModel $model): ProductImageUploadDTO
    {
        Assert::notNull($model->shopwired_image_id);
        $layout = self::layout($model);

        return new ProductImageUploadDTO(
            imageId: new Uuid($model->product_image_id),
            productId: IntId::from($model->image->product_external_id),
            image: $layout?->image($model->shopwired_image_id) ?? self::image($model, $model->shopwired_image_id),
            shopCopy: self::shopCopy($model),
            replacedImageId: $model->replaced_shopwired_image_id,
            layout: $layout,
        );
    }

    private static function shopCopy(ProductImageUploadModel $model): ProductImageShopCopyVersionDTO
    {
        return new ProductImageShopCopyVersionDTO(
            masterVersion: $model->master_version,
            settingsVersion: $model->settings_version,
            width: $model->width,
            height: $model->height,
        );
    }

    private static function layout(ProductImageUploadModel $model): ?ProductImageLayout
    {
        return $model->image_layout === null ? null : new ProductImageLayout(
            \array_map(ProductImage::fromArray(...), $model->image_layout['images']),
            $model->image_layout['variation_image_ids'],
        );
    }

    private static function image(ProductImageUploadModel $model, int $shopwiredImageId): ProductImage
    {
        return new ProductImage(
            id: $shopwiredImageId,
            url: (string) $model->image->shopwired_url,
            description: null,
            sortOrder: (int) $model->image->position,
        );
    }
}
