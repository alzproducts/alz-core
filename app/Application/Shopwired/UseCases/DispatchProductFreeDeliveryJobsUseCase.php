<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;

final readonly class DispatchProductFreeDeliveryJobsUseCase
{
    public function __construct(
        private ShopwiredSyncDispatcherInterface $dispatcher,
    ) {}

    /**
     * @param list<SetFreeDeliveryCommand> $commands
     */
    public function execute(array $commands): void
    {
        foreach ($commands as $command) {
            $this->dispatcher->dispatchFreeDeliveryUpdate($command);
        }
    }
}
