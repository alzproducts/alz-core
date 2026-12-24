<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\ShopwiredPassthroughRequestDTO;
use App\Application\Shopwired\DTOs\ShopwiredPassthroughResponseDTO;
use App\Application\Shopwired\Results\ShopwiredPassthroughFailureResult;

interface ShopwiredPassthroughClientInterface
{
    /**
     * Sends the request once, unchanged, and never waits for a limiter slot.
     */
    public function forward(ShopwiredPassthroughRequestDTO $request): ShopwiredPassthroughResponseDTO|ShopwiredPassthroughFailureResult;
}
