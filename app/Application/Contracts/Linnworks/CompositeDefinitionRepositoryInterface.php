<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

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
     * @throws DatabaseExceptionInterface
     */
    public function mirror(array $definitions): int;
}
