<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunCountsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\RequestedOrderSyncRunDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface OrderSyncRunRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function record(RequestedOrderSyncRunDTO $run): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function addOpenJob(?string $runId): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function removeOpenJob(?string $runId): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function markStarted(?string $runId): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function endJob(?string $runId, OrderSyncRunCountsDTO $counts, bool $failed): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function endRangeJob(?string $runId, int $candidateCount): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function addCounts(?string $runId, OrderSyncRunCountsDTO $counts, bool $failed): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function failRequest(string $runId): void;
}
