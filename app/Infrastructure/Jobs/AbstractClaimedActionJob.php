<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs;

use App\Infrastructure\Jobs\Enums\RetryProfile;
use Illuminate\Contracts\Queue\ShouldBeUnique;

abstract class AbstractClaimedActionJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 75;

    public int $uniqueFor = 300;

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::ClaimedAction;
    }
}
