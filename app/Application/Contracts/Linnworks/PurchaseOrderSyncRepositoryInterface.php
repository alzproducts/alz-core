<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderCore;
use App\Domain\Linnworks\ValueObjects\PurchaseOrderFull;

/**
 * @extends RepositoryWriteInterface<PurchaseOrderFull>
 */
interface PurchaseOrderSyncRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function save(object $entity): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function saveCore(PurchaseOrderCore $purchaseOrder): void;

    /**
     * @param list<PurchaseOrderCore> $purchaseOrders
     *
     * @throws DatabaseExceptionInterface
     */
    public function saveCoresBatch(array $purchaseOrders): void;
}
