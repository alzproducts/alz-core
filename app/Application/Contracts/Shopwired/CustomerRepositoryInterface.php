<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Results\SaveManyResult;
use App\Domain\Customer\ValueObjects\Customer;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;

/**
 * @extends RepositoryWriteInterface<Customer>
 */
interface CustomerRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<int> $customerIds
     *
     * @return array<int, bool>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getTradeStatusByIds(array $customerIds): array;

    /**
     * @param list<Customer> $customers
     *
     * @throws DatabaseUnavailableException
     */
    public function saveCustomersBulk(array $customers, int $batchSize = 500): SaveManyResult;

    /**
     * @param list<string> $presentEmbeds
     *
     * @throws DatabaseExceptionInterface
     */
    public function saveFromWebhook(Customer $customer, array $presentEmbeds = []): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function deleteByExternalId(IntId $externalId): void;
}
