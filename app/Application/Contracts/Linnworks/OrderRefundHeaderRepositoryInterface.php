<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * Repository for Linnworks refund header rows.
 *
 * @extends RepositoryWriteInterface<LinnworksOrderRefundHeaderDTO>
 */
interface OrderRefundHeaderRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * Upsert each header by its Linnworks refund header id, overwriting every stored value; all commit together or none.
     *
     * @param list<LinnworksOrderRefundHeaderDTO> $headers
     *
     * @throws DatabaseOperationFailedException On write failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function upsertAll(array $headers): void;

    /**
     * Delete every stored header whose Linnworks refund header id is not in the list; an empty list deletes nothing.
     *
     * @param list<int> $keepRefundHeaderIds
     *
     * @return int Rows deleted
     *
     * @throws DatabaseOperationFailedException On write failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function deleteAllExcept(array $keepRefundHeaderIds): int;
}
