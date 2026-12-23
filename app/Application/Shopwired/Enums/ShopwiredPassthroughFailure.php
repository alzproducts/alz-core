<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Enums;

enum ShopwiredPassthroughFailure: string
{
    case NoSlot = 'no_slot';

    case NotSent = 'not_sent';

    case OutcomeUnknown = 'outcome_unknown';
}
