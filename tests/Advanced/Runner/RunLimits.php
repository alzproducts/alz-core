<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

final class RunLimits
{
    public const int CAP_MINUTES = 90;

    public const int WORKERS = 3;

    public const string MEMORY_PER_PROCESS = '512M';

    public const int NICENESS = 19;
}
