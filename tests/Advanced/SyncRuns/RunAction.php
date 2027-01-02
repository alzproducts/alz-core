<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

enum RunAction: int
{
    case RunJob = 0;

    case RequestOrders = 1;

    case RequestRange = 2;

    case CatchUp = 3;
}
