<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * @extends RepositoryWriteInterface<CompositeDefinitionDTO>
 */
interface CompositeDefinitionRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param non-empty-list<CompositeDefinitionDTO> $definitions
     *
     * @return int stored definitions deleted because the list no longer holds them
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function mirror(array $definitions): int;
}
