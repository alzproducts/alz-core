<?php

declare(strict_types=1);

namespace App\Application\Contracts\AdSpend;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ValueObjects\DateRange;
use RuntimeException;

interface AdProductSpendSyncDispatcherInterface
{
    /**
     * Queues one sync per range, run one at a time in the given order; a sync that fails permanently stops those after it.
     *
     * @param list<DateRange> $ranges
     *
     * @throws RuntimeException
     */
    public function dispatchSequentialSyncs(AdPlatform $platform, array $ranges): void;
}
