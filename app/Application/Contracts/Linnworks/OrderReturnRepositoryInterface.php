<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * Repository for actioned Linnworks return rows.
 *
 * @extends RepositoryWriteInterface<LinnworksOrderReturnDTO>
 */
interface OrderReturnRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * Upsert each return by its Linnworks return id, overwriting every stored value; all commit together or none.
     *
     * @param list<LinnworksOrderReturnDTO> $returns
     *
     * @throws DatabaseOperationFailedException On write failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function upsertAll(array $returns): void;
}
