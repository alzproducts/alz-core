<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

interface ShopwiredSyncDispatcherInterface
{
    public function dispatchOrderSync(IntId $entityId): void;

    public function dispatchProductSync(IntId $entityId): void;

    public function dispatchCustomerSync(IntId $entityId): void;

    public function dispatchBrandSync(IntId $entityId): void;

    public function dispatchCategorySync(IntId $entityId): void;

    public function dispatchOrdersRangeSync(DateTimeImmutable $from, DateTimeImmutable $to): void;

    public function dispatchAllProductsSync(): void;

    public function dispatchCustomFieldsSync(): void;

    public function dispatchFilterGroupsSync(): void;

    public function dispatchFreeDeliveryUpdate(SetFreeDeliveryCommand $command): void;

    public function dispatchReconcileComparePrice(IntId $productId): void;

    /**
     * @param list<IntId> $addCategoryIds
     * @param list<IntId> $removeCategoryIds
     */
    public function dispatchCategoryMembershipUpdate(
        IntId $productId,
        array $addCategoryIds,
        array $removeCategoryIds,
    ): void;

    /**
     * @param list<IntId> $relatedProductIds
     */
    public function dispatchRelatedProductsUpdate(
        IntId $productId,
        array $relatedProductIds,
    ): void;

}
