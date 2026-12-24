<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderTotalsDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use DateTimeImmutable;

interface OrderTotalsQueryRepositoryInterface
{
    /**
     * @return list<SourceOrderTotalsDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function placedIn(DateTimeImmutable $from, DateTimeImmutable $before): array;
}
