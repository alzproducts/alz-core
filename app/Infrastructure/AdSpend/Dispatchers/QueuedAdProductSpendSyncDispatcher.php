<?php

declare(strict_types=1);

namespace App\Infrastructure\AdSpend\Dispatchers;

use App\Application\Contracts\AdSpend\AdProductSpendSyncDispatcherInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Shared\ValueObjects\DateFormat;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\AdSpend\SyncAdProductDailySpendJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Override;
use RuntimeException;
use Throwable;

final readonly class QueuedAdProductSpendSyncDispatcher implements AdProductSpendSyncDispatcherInterface
{
    /**
     * @throws RuntimeException
     */
    #[Override]
    public function dispatchSequentialSyncs(AdPlatform $platform, array $ranges): void
    {
        if ($ranges === []) {
            return;
        }

        $context = [
            'platform' => $platform->value,
            'from' => $ranges[0]->from->format(DateFormat::DEFAULT_DATE_FORMAT),
            'to' => $ranges[\array_key_last($ranges)]->to->format(DateFormat::DEFAULT_DATE_FORMAT),
        ];

        Bus::chain(\array_map(
            static fn(DateRange $range): SyncAdProductDailySpendJob => new SyncAdProductDailySpendJob($platform, $range->from, $range->to),
            $ranges,
        ))->catch(static function (Throwable $e) use ($context): void {
            Log::error('Ad product spend backfill chain stopped, any later months not synced', [...$context, 'exception' => $e::class]);
        })->dispatch();
    }
}
