<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\Product\Commands\SetFreeDeliveryCommand;
use Psr\Log\LoggerInterface;

final readonly class DispatchProductFreeDeliveryJobsUseCase
{
    public function __construct(
        private ShopwiredSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<SetFreeDeliveryCommand> $commands
     */
    public function execute(array $commands): void
    {
        $this->logger->info('Dispatching product free delivery updates', ['count' => \count($commands)]);

        foreach ($commands as $command) {
            $this->dispatcher->dispatchFreeDeliveryUpdate($command);
        }
    }
}
