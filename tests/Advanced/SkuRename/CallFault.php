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

    case LoginExpired = 3;

    case UnreadableAnswer = 4;

    case Unavailable = 5;

    case ReplyLost = 6;

    case WorkerDiesBefore = 7;

    case WorkerDiesAfter = 8;
}
