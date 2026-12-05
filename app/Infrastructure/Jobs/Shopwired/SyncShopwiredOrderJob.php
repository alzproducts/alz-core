<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final class SyncShopwiredOrderJob extends AbstractSyncShopwiredEntityJob
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(
        OrderClientInterface $client,
        OrderRepositoryInterface $repo,
        LoggerInterface $logger,
    ): void {
        $order = $client->getOrderById($this->entityId->value);
        $repo->save($order);
        $logger->info('Order sync complete', ['order_id' => $this->entityId->value]);
    }

    protected function uniqueIdPrefix(): string
    {
        return 'sync-shopwired-order-';
    }

}
