<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Enums;

enum CustomerFailureKind: string
{
    case Inactive = 'inactive';

    case NameClash = 'name_clash';

    case Faulted = 'faulted';
}
