<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Enums;

enum DryRunVerdict: string
{
    case Match = 'match';
    case Warning = 'warning';
}
