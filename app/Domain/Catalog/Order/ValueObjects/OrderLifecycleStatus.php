<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

enum OrderLifecycleStatus: string
{
    case Processing = 'processing';
    case Dispatched = 'dispatched';
    case PartDispatched = 'part_dispatched';
    case PartRefunded = 'part_refunded';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
}
