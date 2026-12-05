<?php

declare(strict_types=1);

namespace App\Application\Linnworks\Enums;

enum PurchaseOrderDepth
{
    case Header;
    case Core;
    case Full;
}
