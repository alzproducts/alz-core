<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Dispatchers;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Shopwired\Enums\OrderBackfillTrigger;
use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;
use App\Domain\ValueObjects\DateRange;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Shopwired\ReconcileShopwiredComparePriceJob;
use App\Infrastructure\Jobs\Shopwired\SetProductFreeDeliveryJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredBrandJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCategoryJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCustomerJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCustomFieldsJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredFilterGroupsJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrderJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrdersRangeJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredProductJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredProductsJob;
use App\Infrastructure\Jobs\Shopwired\UpdateProductCategoryMembershipJob;
use App\Infrastructure\Jobs\Shopwired\UpdateProductCustomFieldsJob;
use Override;

final readonly class QueuedShopwiredSyncDispatcher implements ShopwiredSyncDispatcherInterface
{
    #[Override]
    public function dispatchOrderSync(IntId $entityId): void
    {
        SyncShopwiredOrderJob::dispatch($entityId);
    }

    #[Override]
    public function dispatchProductSync(IntId $entityId): void
    {
        SyncShopwiredProductJob::dispatch($entityId);
    }

    #[Override]
    public function dispatchCustomerSync(IntId $entityId): void
    {
        SyncShopwiredCustomerJob::dispatch($entityId);
    }

    #[Override]
    public function dispatchBrandSync(IntId $entityId): void
    {
        SyncShopwiredBrandJob::dispatch($entityId);
    }

    #[Override]
    public function dispatchCategorySync(IntId $entityId): void
    {
        SyncShopwiredCategoryJob::dispatch($entityId);
    }

    #[Override]
    public function dispatchOrdersRangeSync(DateRange $range, OrderBackfillTrigger $trigger): void
    {
        $queue = match ($trigger) {
            OrderBackfillTrigger::Command => QueueName::Low,
            OrderBackfillTrigger::MonthlySchedule => QueueName::Background,
        };

        SyncShopwiredOrdersRangeJob::dispatch($range->from, $range->to)->onQueue($queue->value);
    }

    #[Override]
    public function dispatchAllProductsSync(): void
    {
        SyncShopwiredProductsJob::dispatch();
    }

    #[Override]
    public function dispatchCustomFieldsSync(): void
    {
        SyncShopwiredCustomFieldsJob::dispatch();
    }

    #[Override]
    public function dispatchFilterGroupsSync(): void
    {
        SyncShopwiredFilterGroupsJob::dispatch();
    }

    #[Override]
    public function dispatchFreeDeliveryUpdate(SetFreeDeliveryCommand $command): void
    {
        SetProductFreeDeliveryJob::dispatch($command);
    }

    #[Override]
    public function dispatchReconcileComparePrice(IntId $productId): void
    {
        ReconcileShopwiredComparePriceJob::dispatch($productId)->delay(\now()->addMinutes(2));
    }

    /**
     * @param  list<IntId>  $addCategoryIds
     * @param  list<IntId>  $removeCategoryIds
     */
    #[Override]
    public function dispatchCategoryMembershipUpdate(
        IntId $productId,
        array $addCategoryIds,
        array $removeCategoryIds,
    ): void {
        UpdateProductCategoryMembershipJob::dispatch($productId, $addCategoryIds, $removeCategoryIds);
    }

    #[Override]
    public function dispatchRelatedProductsUpdate(
        IntId $productId,
        array $relatedProductIds,
    ): void {
        UpdateProductCustomFieldsJob::dispatch(
            $productId,
            ['related_products' => \array_map(static fn(IntId $id): int => $id->value, $relatedProductIds)],
        );
    }

}
