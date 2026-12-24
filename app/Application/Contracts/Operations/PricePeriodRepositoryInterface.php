<?php

declare(strict_types=1);

namespace App\Application\Contracts\Operations;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Operations\ValueObjects\PriceSnapshot;

interface PricePeriodRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function recordPriceChange(PriceSnapshot $snapshot): void;
}
