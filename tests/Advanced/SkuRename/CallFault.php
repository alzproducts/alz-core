<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

/**
 * What goes wrong with one call. The first case is a call with no fault, so failing histories shrink towards it.
 */
enum CallFault: int
{
    case None = 0;

    case Refused = 1;

    case NotFound = 2;

    case Unavailable = 3;

    case ReplyLost = 4;

    case WorkerDiesBefore = 5;

    case WorkerDiesAfter = 6;
}
