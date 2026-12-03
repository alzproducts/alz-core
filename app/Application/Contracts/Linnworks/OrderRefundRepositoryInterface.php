<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * Repository for Linnworks refund rows.
 *
 * @extends RepositoryWriteInterface<LinnworksOrderRefundDTO>
 */
interface OrderRefundRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * Upsert each refund by its Linnworks refund row id, overwriting every stored value; all commit together or none.
     *
     * @param list<LinnworksOrderRefundDTO> $refunds
     *
     * @throws DatabaseOperationFailedException On write failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function upsertAll(array $refunds): void;

    /**
     * Delete every stored refund whose Linnworks refund row id is not in the list; an empty list deletes nothing.
     *
     * @param list<string> $keepRefundRowIds
     *
     * @return int Rows deleted
     *
     * @throws DatabaseOperationFailedException On write failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function deleteAllExcept(array $keepRefundRowIds): int;
}
