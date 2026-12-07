<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\UseCases;

use App\Application\Contracts\Mixpanel\MixpanelSyncDispatcherInterface;
use Psr\Log\LoggerInterface;

final readonly class ProcessCampaignLookupSyncUseCase
{
    public function __construct(
        private MixpanelSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    public function execute(): void
    {
        $this->logger->info('Dispatching Mixpanel campaign lookup sync');

        $this->dispatcher->dispatchCampaignLookupSync();
    }
}
