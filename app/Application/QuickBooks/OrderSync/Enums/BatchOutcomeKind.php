<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Enums;

enum BatchOutcomeKind: string
{
    case Created = 'created';

    case Faulted = 'faulted';

    case RateLimited = 'rate_limited';

    case Ambiguous = 'ambiguous';
}
