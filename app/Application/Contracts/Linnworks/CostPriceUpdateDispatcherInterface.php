<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;

interface CostPriceUpdateDispatcherInterface
{
    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     */
    public function dispatchCostPriceBatch(string $supplierName, array $commands, EarlierPrices $earlierCosts): void;
}
