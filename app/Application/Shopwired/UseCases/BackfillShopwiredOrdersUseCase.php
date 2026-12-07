<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class BackfillShopwiredOrdersUseCase
{
    public function __construct(
        private ShopwiredSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<array{from: DateTimeImmutable, to: DateTimeImmutable}> $ranges
     */
    public function execute(array $ranges): int
    {
        $this->logger->info('Dispatching ShopWired orders backfill', ['range_count' => \count($ranges)]);

        foreach ($ranges as $range) {
            $this->dispatcher->dispatchOrdersRangeSync($range['from'], $range['to']);
        }

        return \count($ranges);
    }
}
