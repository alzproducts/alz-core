<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;

/**
 * @extends RepositoryWriteInterface<LinnworksOrderRelationDTO>
 */
interface OrderRelationRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param non-empty-list<LinnworksOrderRelationDTO> $relations
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function mirror(array $relations): int;

    /**
     * Ids of `ORDER MERGE` children whose stored order is not cancelled; a child with no stored order is left out.
     *
     * @return list<Guid>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function uncancelledMergeChildOrderIds(): array;
}
