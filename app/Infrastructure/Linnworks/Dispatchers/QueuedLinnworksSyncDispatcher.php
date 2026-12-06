<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Dispatchers;

use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksStockItemsJob;
use App\Infrastructure\Jobs\Linnworks\SyncStockItemJob;
use Override;

final readonly class QueuedLinnworksSyncDispatcher implements LinnworksSyncDispatcherInterface
{
    #[Override]
    public function dispatchStockItemSync(Guid $stockItemId): void
    {
        SyncStockItemJob::dispatch($stockItemId);
    }

    #[Override]
    public function dispatchFullStockItemsSync(): void
    {
        SyncLinnworksStockItemsJob::dispatch();
    }
}
