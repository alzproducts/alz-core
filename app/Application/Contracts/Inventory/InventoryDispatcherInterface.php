<?php

declare(strict_types=1);

namespace App\Application\Contracts\Inventory;

use App\Domain\Inventory\Commands\UpdateSkuCommand;

interface InventoryDispatcherInterface
{
    /**
     * @return bool true when the update was enqueued, false when the queue refused it
     */
    public function dispatchSkuUpdate(UpdateSkuCommand $command): bool;
}
