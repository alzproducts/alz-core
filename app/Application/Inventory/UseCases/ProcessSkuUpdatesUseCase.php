<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\InventoryDispatcherInterface;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use Psr\Log\LoggerInterface;

final readonly class ProcessSkuUpdatesUseCase
{
    public function __construct(
        private InventoryDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<UpdateSkuCommand> $commands
     *
     * @return int the number of updates actually enqueued
     */
    public function execute(array $commands): int
    {
        $this->logger->info('Dispatching SKU updates', ['count' => \count($commands)]);

        $enqueued = 0;
        foreach ($commands as $command) {
            if ($this->dispatcher->dispatchSkuUpdate($command)) {
                $enqueued++;
            }
        }

        $this->logger->info('SKU updates enqueued', ['enqueued' => $enqueued]);

        return $enqueued;
    }
}
