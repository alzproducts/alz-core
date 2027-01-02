<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\ValueObjects\IntId;

interface SellingPriceUpdateDispatcherInterface
{
    /**
     * @param non-empty-list<UpdatePriceCommand> $commands
     */
    public function dispatchSellingPriceBatch(IntId $productId, array $commands, EarlierPrices $earlierPrices): void;
}
