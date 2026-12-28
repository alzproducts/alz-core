<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\CostPriceChangeCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface CostPriceChangeLogRepositoryInterface
{
    /**
     * @param list<CostPriceChangeCommand> $changes
     *
     * @throws DatabaseExceptionInterface
     */
    public function record(array $changes): void;
}
