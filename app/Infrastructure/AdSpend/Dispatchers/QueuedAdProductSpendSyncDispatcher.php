<?php

declare(strict_types=1);

namespace App\Infrastructure\AdSpend\Dispatchers;

use App\Application\Contracts\AdSpend\AdProductSpendSyncDispatcherInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use Override;

final readonly class QueuedAdProductSpendSyncDispatcher implements AdProductSpendSyncDispatcherInterface
{
    #[Override]
    public function dispatchRangeSync(AdPlatform $platform, DateRange $range): void
    {
        SyncAdProductDailySpendJob::dispatch($platform, $range->from, $range->to);
    }
}
