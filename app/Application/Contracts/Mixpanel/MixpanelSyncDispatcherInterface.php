<?php

declare(strict_types=1);

namespace App\Application\Contracts\Mixpanel;

interface MixpanelSyncDispatcherInterface
{
    public function dispatchCampaignLookupSync(): void;
}
