<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Enums;

enum RefundAction: string
{
    case Send = 'send';
    case AlreadyMade = 'already_made';
    case Blocked = 'blocked';
}
