<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

/**
 * @extends RepositoryWriteInterface<LinnworksOrderReturnDTO>
 */
interface OrderReturnRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<LinnworksOrderReturnDTO> $returns
     *
     * @throws DatabaseExceptionInterface
     */
    public function upsertAll(array $returns): void;

    /**
     * @param list<int> $keepReturnIds
     *
     * @throws DatabaseExceptionInterface
     */
    public function deleteAllExcept(array $keepReturnIds): int;
}
