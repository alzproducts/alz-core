<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

enum FilterChangeKind: string
{
    case ReplaceSlot = 'replace slot';

    case ClearSlot = 'clear slot';

    case AddValue = 'add value';

    case RemoveValue = 'remove value';
}
