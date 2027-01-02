<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

/**
 * What one attempt of a chunk meets on its way to QuickBooks.
 */
enum ChunkFate: int
{
    case ReachesQuickBooks = 0;

    case QuickBooksIsDown = 1;

    case RunsOutOfTime = 2;

    case TokenServiceIsDown = 3;

    case TokenIsRejected = 4;

    case NoFreeSlot = 5;
}
