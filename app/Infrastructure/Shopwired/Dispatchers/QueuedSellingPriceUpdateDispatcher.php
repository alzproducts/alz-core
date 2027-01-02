<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Dispatchers;

use App\Application\Contracts\Shopwired\SellingPriceUpdateDispatcherInterface;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\UpdateSellingPriceBatchJob;
use Override;

final readonly class QueuedSellingPriceUpdateDispatcher implements SellingPriceUpdateDispatcherInterface
{
    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     */
    #[Override]
    public function dispatchSellingPriceBatch(IntId $productId, array $commands, EarlierPrices $earlierPrices): void
    {
        UpdateSellingPriceBatchJob::dispatch($productId, $commands, $earlierPrices);
    }
}
