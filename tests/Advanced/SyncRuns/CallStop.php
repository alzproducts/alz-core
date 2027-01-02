<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

/**
 * What stops a worker at one call to the run table or the queue. The first case is no stop, so failing histories shrink towards it.
 */
enum CallStop: int
{
    case None = 0;

    case Fails = 1;

    case DiesBefore = 2;

    case DiesAfter = 3;
}
