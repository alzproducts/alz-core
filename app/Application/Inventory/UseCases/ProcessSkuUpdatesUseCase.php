<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\InventoryDispatcherInterface;
use App\Domain\Inventory\Commands\UpdateSkuCommand;

final readonly class ProcessSkuUpdatesUseCase
{
    public function __construct(
        private InventoryDispatcherInterface $dispatcher,
    ) {}

    /**
     * @param list<UpdateSkuCommand> $commands
     */
    public function execute(array $commands): int
    {
        foreach ($commands as $command) {
            $this->dispatcher->dispatchSkuUpdate($command);
        }

        return \count($commands);
    }
}
