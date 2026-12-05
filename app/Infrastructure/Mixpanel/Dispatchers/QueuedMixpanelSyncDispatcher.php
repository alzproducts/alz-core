<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\Dispatchers;

use App\Application\Contracts\Mixpanel\MixpanelSyncDispatcherInterface;
use App\Infrastructure\Jobs\Mixpanel\SyncCampaignLookupTableJob;
use Override;

final readonly class QueuedMixpanelSyncDispatcher implements MixpanelSyncDispatcherInterface
{
    #[Override]
    public function dispatchCampaignLookupSync(): void
    {
        SyncCampaignLookupTableJob::dispatch();
    }
}
