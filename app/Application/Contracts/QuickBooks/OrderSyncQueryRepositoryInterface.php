<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\FailedOrderSyncDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncStateDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\PaginatedList;

interface OrderSyncQueryRepositoryInterface
{
    /**
     * @param list<int> $references
     *
     * @return array<int, OrderSyncStateDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function statesFor(string $realmId, array $references): array;

    /**
     * @return PaginatedList<FailedOrderSyncDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function paginateFailed(string $realmId, PageRequest $page): PaginatedList;
}
