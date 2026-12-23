<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Inventory\ValueObjects\Supplier;

/**
 * @extends RepositoryWriteInterface<Supplier>
 */
interface SupplierRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<Supplier> $suppliers
     *
     * @throws DatabaseUnavailableException
     */
    public function saveSuppliersBulk(array $suppliers): SaveManyResult;

    /**
     * @param list<string> $pkSupplierIds
     *
     * @throws DatabaseExceptionInterface
     */
    public function deleteWhereNotIn(array $pkSupplierIds): int;
}
