<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Dispatchers;

use App\Application\Contracts\Linnworks\CostPriceUpdateDispatcherInterface;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Infrastructure\Jobs\Linnworks\UpdateCostPriceBatchJob;
use Override;

final readonly class QueuedCostPriceUpdateDispatcher implements CostPriceUpdateDispatcherInterface
{
    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     */
    #[Override]
    public function dispatchCostPriceBatch(string $supplierName, array $commands, EarlierPrices $earlierCosts): void
    {
        UpdateCostPriceBatchJob::dispatch($supplierName, $commands, $earlierCosts);
    }
}
