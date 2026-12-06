<?php

declare(strict_types=1);

namespace App\Application\Contracts\Inventory;

use App\Domain\Inventory\Commands\UpdateSkuCommand;

interface InventoryDispatcherInterface
{
    public function dispatchSkuUpdate(UpdateSkuCommand $command): void;
}
