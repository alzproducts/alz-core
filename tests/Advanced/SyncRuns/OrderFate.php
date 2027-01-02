<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;

/**
 * What one attempt finds for one order.
 */
enum OrderFate: int
{
    case Posts = 0;

    case PostedBefore = 1;

    case Cancelled = 2;

    case HasNoLines = 3;

    case InProgressElsewhere = 4;

    /**
     * The final outcome of an attempt that QuickBooks answers in time.
     */
    public function outcome(): SyncOutcome
    {
        return match ($this) {
            self::Posts => SyncOutcome::Synced,
            self::PostedBefore => SyncOutcome::AlreadySynced,
            self::Cancelled => SyncOutcome::Skipped,
            self::HasNoLines => SyncOutcome::Failed,
            self::InProgressElsewhere => SyncOutcome::NotAttempted,
        };
    }
}
