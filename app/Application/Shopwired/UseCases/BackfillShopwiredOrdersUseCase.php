<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Shopwired\Enums\OrderBackfillTrigger;
use App\Domain\ValueObjects\DateRange;
use Psr\Log\LoggerInterface;

final readonly class BackfillShopwiredOrdersUseCase
{
    public function __construct(
        private ShopwiredSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<DateRange> $ranges
     */
    public function execute(array $ranges, OrderBackfillTrigger $trigger): int
    {
        $this->logger->info('Dispatching ShopWired orders backfill', ['range_count' => \count($ranges)]);

        foreach ($ranges as $range) {
            $this->dispatcher->dispatchOrdersRangeSync($range, $trigger);
        }

        return \count($ranges);
    }
}
