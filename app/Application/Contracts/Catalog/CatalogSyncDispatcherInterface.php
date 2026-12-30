<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Enums\CustomLabelField;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

interface CatalogSyncDispatcherInterface
{
    public function dispatchLabelUpdate(IntId $productId, CustomLabelField $field, ?string $value): void;

    /**
     * @param list<string>|null $values
     */
    public function dispatchFilterUpdate(IntId $productId, int $optionNo, ?array $values): void;

    public function dispatchFilterValueChange(IntId $productId, int $optionNo, FilterValueChange $change): void;

    public function dispatchSortOrderUpdate(IntId $productId, int $sortOrder): void;

    /**
     * Makes the image's shop copy again, from its current master.
     */
    public function dispatchShopCopyUpdate(Uuid $imageId): void;

    public function dispatchShopCopyUpload(Uuid $imageId, IntId $productId): void;

    /**
     * Deletes a removed image from ShopWired.
     */
    public function dispatchImageRemoval(Uuid $imageId, IntId $productId): void;

    /**
     * Gives an image without a master the file that ShopWired serves.
     */
    public function dispatchImageImport(Uuid $imageId, int $delaySeconds): void;

    /**
     * Compares the file that ShopWired serves for the image with the image's record.
     */
    public function dispatchImageHealthCheck(Uuid $imageId, int $delaySeconds): void;

    /**
     * Deletes an image that nobody has used for years, with its files.
     */
    public function dispatchOrphanedImageCleanup(Uuid $imageId): void;
}
