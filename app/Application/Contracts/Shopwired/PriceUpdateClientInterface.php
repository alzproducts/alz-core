<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface PriceUpdateClientInterface
{
    /**
     * @param list<UpdatePriceCommand> $commands
     *
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     */
    public function updatePrices(array $commands): PriceUpdateClientResult;
}
