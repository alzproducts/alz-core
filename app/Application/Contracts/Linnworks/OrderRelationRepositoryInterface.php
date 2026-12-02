<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * Repository for the Linnworks order relation mirror.
 *
 * @extends RepositoryWriteInterface<LinnworksOrderRelationDTO>
 */
interface OrderRelationRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * Make the stored relations match the given set: upsert each relation by its Linnworks id,
     * overwriting parent, child and link type, then delete every stored relation the set lacks.
     *
     * Both steps commit together or not at all.
     *
     * @param non-empty-list<LinnworksOrderRelationDTO> $relations
     *
     * @return int Number of stale relations deleted
     *
     * @throws DatabaseOperationFailedException On write failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function mirror(array $relations): int;
}
