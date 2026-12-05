<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Enums;

enum LinnworksLogLevel: string
{
    case Info = 'info';
    case Debug = 'debug';
}
