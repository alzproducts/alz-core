<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum SkuUpdateType: string
{
    case Provided = 'provided';
    case Generated = 'generated';
}
