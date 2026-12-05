<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Queries\Conversation\Enums;

enum SortField: string
{
    case WaitingSince = 'waitingSince';
    case CreatedAt = 'createdAt';
    case ModifiedAt = 'modifiedAt';
    case Number = 'number';
}
