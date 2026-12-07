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
     */
    public function execute(array $commands): int
    {
        $this->logger->info('Dispatching SKU updates', ['count' => \count($commands)]);

        foreach ($commands as $command) {
            $this->dispatcher->dispatchSkuUpdate($command);
        }

        return \count($commands);
    }
}
