<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\Enums;

enum PreOrderStatus: string
{
    case None = 'none';
    case Partial = 'partial';
    case Full = 'full';
}
