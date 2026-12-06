<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\UseCases;

use App\Application\Contracts\Mixpanel\MixpanelSyncDispatcherInterface;

final readonly class ProcessCampaignLookupSyncUseCase
{
    public function __construct(
        private MixpanelSyncDispatcherInterface $dispatcher,
    ) {}

    public function execute(): void
    {
        $this->dispatcher->dispatchCampaignLookupSync();
    }
}
