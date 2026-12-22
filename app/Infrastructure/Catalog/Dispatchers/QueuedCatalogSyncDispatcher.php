<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Dispatchers;

use App\Application\Catalog\Enums\CustomLabelField;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Catalog\SetProductLabelJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductFilterJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductSortOrderJob;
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
}
