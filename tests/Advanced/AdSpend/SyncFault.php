<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

/**
 * What stops a sync at one of its fetch windows. The first case is no fault, so failing histories shrink towards it.
 */
enum SyncFault: int
{
    case None = 0;

    case FetchFails = 1;

    case SaveFails = 2;

    case DiesAfterSaving = 3;
}
