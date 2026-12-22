<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

enum ReplayStatus: string
{
    case Reproduced = 'reproduced';
    case NotReproduced = 'not-reproduced';
    case NotReplayed = 'not-replayed';
}
