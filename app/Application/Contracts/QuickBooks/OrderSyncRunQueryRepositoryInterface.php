<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\PaginatedList;

interface OrderSyncRunQueryRepositoryInterface
{
    /**
     * @return PaginatedList<OrderSyncRunDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function paginate(PageRequest $page): PaginatedList;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function latestFor(OrderSyncTrigger $trigger): ?OrderSyncRunDTO;
}
