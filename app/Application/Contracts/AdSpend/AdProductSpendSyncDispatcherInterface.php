<?php

declare(strict_types=1);

namespace App\Application\Contracts\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;

interface AdProductSpendSyncDispatcherInterface
{
    public function dispatchRangeSync(AdPlatform $platform, DateRange $range): void;
}
