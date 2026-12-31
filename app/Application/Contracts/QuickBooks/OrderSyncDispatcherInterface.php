<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRunDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface OrderSyncDispatcherInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function dispatchRange(OrderRangeRunDTO $run): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function dispatchChunk(OrderChunkRunDTO $run): void;
}
