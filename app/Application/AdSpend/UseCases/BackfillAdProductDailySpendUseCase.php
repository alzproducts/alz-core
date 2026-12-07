<?php

declare(strict_types=1);

namespace App\Application\AdSpend\UseCases;

use App\Application\Contracts\AdSpend\AdProductSpendSyncDispatcherInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class BackfillAdProductDailySpendUseCase
{
    public function __construct(
        private AdProductSpendSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<AdPlatform> $platforms
     * @param list<DateRange> $ranges oldest first
     *
     * @return int jobs dispatched
     *
     * @throws RuntimeException
     */
    public function execute(array $platforms, array $ranges): int
    {
        $this->logger->info('Dispatching ad product daily spend backfill', [
            'platforms' => \array_map(static fn(AdPlatform $platform): string => $platform->value, $platforms),
            'ranges' => \count($ranges),
        ]);

        foreach ($platforms as $platform) {
            $this->dispatcher->dispatchSequentialSyncs($platform, $ranges);
        }

        $dispatched = \count($platforms) * \count($ranges);
        $this->logger->info('Ad product daily spend backfill dispatched', ['jobs' => $dispatched]);

        return $dispatched;
    }
}
