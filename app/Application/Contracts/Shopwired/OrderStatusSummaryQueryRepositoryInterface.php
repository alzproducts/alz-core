<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\OrderStatusSummaryDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface OrderStatusSummaryQueryRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function getSummary(): OrderStatusSummaryDTO;
}
