<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Queries\Conversation\Enums;

enum SortOrder: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
