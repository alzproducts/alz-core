<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Dispatchers;

use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\Catalog\CleanupOrphanedProductImageJob;
use App\Infrastructure\Jobs\Catalog\CleanupRemovedProductImageJob;
use App\Infrastructure\Jobs\Catalog\RecordImportedProductImageJob;
use App\Infrastructure\Jobs\Catalog\RecordProductImageHealthJob;
use App\Infrastructure\Jobs\Catalog\SetProductLabelJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductFilterJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductImageShopCopyJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductSortOrderJob;
use App\Infrastructure\Jobs\Catalog\UpdateShopwiredProductImageJob;
use Override;

final readonly class QueuedCatalogSyncDispatcher implements CatalogSyncDispatcherInterface
{
    #[Override]
    public function dispatchLabelUpdate(IntId $productId, CustomLabelField $field, ?string $value): void
    {
        SetProductLabelJob::dispatch($productId, $field, $value);
    }

    #[Override]
    public function dispatchFilterUpdate(IntId $productId, int $optionNo, ?array $values): void
    {
        UpdateProductFilterJob::dispatch($productId, $optionNo, $values);
    }

    #[Override]
    public function dispatchFilterValueChange(IntId $productId, int $optionNo, FilterValueChange $change): void
    {
        UpdateProductFilterJob::dispatch($productId, $optionNo, $change);
    }

    #[Override]
    public function dispatchSortOrderUpdate(IntId $productId, int $sortOrder): void
    {
        UpdateProductSortOrderJob::dispatch($productId, $sortOrder);
    }

    #[Override]
    public function dispatchShopCopyUpdate(Uuid $imageId): void
    {
        UpdateProductImageShopCopyJob::dispatch($imageId);
    }

    #[Override]
    public function dispatchShopCopyUpload(Uuid $imageId, IntId $productId): void
    {
        UpdateShopwiredProductImageJob::dispatch($imageId, $productId);
    }

    #[Override]
    public function dispatchImageRemoval(Uuid $imageId, IntId $productId): void
    {
        CleanupRemovedProductImageJob::dispatch($imageId, $productId);
    }

    #[Override]
    public function dispatchImageImport(Uuid $imageId, int $delaySeconds): void
    {
        RecordImportedProductImageJob::dispatch($imageId)->delay($delaySeconds);
    }

    #[Override]
    public function dispatchImageHealthCheck(Uuid $imageId, int $delaySeconds): void
    {
        RecordProductImageHealthJob::dispatch($imageId)->delay($delaySeconds);
    }

    #[Override]
    public function dispatchOrphanedImageCleanup(Uuid $imageId): void
    {
        CleanupOrphanedProductImageJob::dispatch($imageId);
    }
}
