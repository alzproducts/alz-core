<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Results\StockUpdateResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;

interface StockClientInterface
{
    /**
     * @param list<ItemStockLevel> $items
     *
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     */
    public function updateStockQuantity(array $items): StockUpdateResult;
}
