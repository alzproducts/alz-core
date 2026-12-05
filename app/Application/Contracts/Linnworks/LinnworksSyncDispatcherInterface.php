<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Domain\ValueObjects\Guid;

interface LinnworksSyncDispatcherInterface
{
    public function dispatchStockItemSync(Guid $stockItemId): void;

    public function dispatchFullStockItemsSync(): void;
}
