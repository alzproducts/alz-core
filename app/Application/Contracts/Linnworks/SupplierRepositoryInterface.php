<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\ValueObjects\Supplier;

/**
 * @extends RepositoryWriteInterface<Supplier>
 */
interface SupplierRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<Supplier> $suppliers
     *
     * @throws ExternalServiceUnavailableException
     */
    public function saveSuppliersBulk(array $suppliers): SaveManyResult;

    /**
     * @param list<string> $pkSupplierIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhereNotIn(array $pkSupplierIds): int;
}
