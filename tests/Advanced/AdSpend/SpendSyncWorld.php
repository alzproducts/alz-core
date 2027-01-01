<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\AdSpend\UseCases\SyncAdProductDailySpendUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Psr\Log\NullLogger;

/**
 * The real sync between two in-memory ad platforms and an in-memory table.
 *
 * @phpstan-import-type Restated from SpendHistory
 * @phpstan-import-type Sync from SpendHistory
 */
final readonly class SpendSyncWorld
{
    public InMemorySpendTable $table;

    private InMemoryAdPlatform $google;

    private InMemoryAdPlatform $bing;

    private SyncStop $stop;

    private SyncAdProductDailySpendUseCase $sync;

    /**
     * @param positive-int $windowDays
     */
    public function __construct(int $windowDays)
    {
        $this->stop = new SyncStop();
        $this->table = new InMemorySpendTable($this->stop);
        $this->google = new InMemoryAdPlatform(AdPlatform::Google, $windowDays, $this->stop);
        $this->bing = new InMemoryAdPlatform(AdPlatform::Bing, $windowDays, $this->stop);
        $this->sync = new SyncAdProductDailySpendUseCase(
            new ProductSpendClientResolverService([$this->google, $this->bing]),
            $this->table,
            new NullLogger(),
        );
    }

    public function platform(AdPlatform $platform): InMemoryAdPlatform
    {
        return match ($platform) {
            AdPlatform::Google => $this->google,
            AdPlatform::Bing => $this->bing,
        };
    }

    /**
     * @param Restated $step
     */
    public function restate(array $step): void
    {
        $this->platform(AdPlatform::from($step['platform']))
            ->restate(SpendCalendar::date($step['day']), $step['campaignId'], $step['item'], $step['lines']);
    }

    /**
     * @param Sync $step
     *
     * @return bool whether the sync finished
     */
    public function sync(array $step): bool
    {
        $this->stop->startSync(SyncFault::from($step['fault']), $step['windowsBefore']);
        $platform = AdPlatform::from($step['platform']);
        $this->platform($platform)->startSync();

        try {
            $this->sync->execute($platform, SpendCalendar::range($step['firstDay'], $step['lastDay']));

            return true;
        } catch (ExternalServiceUnavailableException|DatabaseOperationFailedException|WorkerDiedError $stopped) {
            return $this->stop->met ? false : throw $stopped;
        }
    }

    public function wasStopped(): bool
    {
        return $this->stop->met;
    }
}
