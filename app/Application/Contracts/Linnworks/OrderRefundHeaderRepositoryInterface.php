<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

/**
 * @extends RepositoryWriteInterface<LinnworksOrderRefundHeaderDTO>
 */
interface OrderRefundHeaderRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<LinnworksOrderRefundHeaderDTO> $headers
     *
     * @throws DatabaseExceptionInterface
     */
    public function upsertAll(array $headers): void;

    /**
     * @param list<int> $keepRefundHeaderIds
     *
     * @throws DatabaseExceptionInterface
     */
    public function deleteAllExcept(array $keepRefundHeaderIds): int;
}
