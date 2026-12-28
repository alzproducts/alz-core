<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\CustomerClientInterface;
use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Psr\Log\LoggerInterface;

final class SyncShopwiredCustomerJob extends AbstractSyncShopwiredEntityJob
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function handle(
        CustomerClientInterface $client,
        CustomerRepositoryInterface $repo,
        LoggerInterface $logger,
    ): void {
        $customer = $client->getCustomerById($this->entityId->value);
        $repo->save($customer);
        $logger->info('Customer sync complete', ['customer_id' => $this->entityId->value]);
    }

    protected function uniqueIdPrefix(): string
    {
        return 'sync-shopwired-customer-';
    }

}
