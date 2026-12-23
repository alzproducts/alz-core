<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Guid;

/**
 * @extends RepositoryWriteInterface<LinnworksOrderRelationDTO>
 */
interface OrderRelationRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param non-empty-list<LinnworksOrderRelationDTO> $relations
     *
     * @throws DatabaseExceptionInterface
     */
    public function mirror(array $relations): int;

    /**
     * Ids of `ORDER MERGE` children whose stored order is not cancelled; a child with no stored order is left out.
     *
     * @return list<Guid>
     *
     * @throws DatabaseExceptionInterface
     */
    public function uncancelledMergeChildOrderIds(): array;
}
