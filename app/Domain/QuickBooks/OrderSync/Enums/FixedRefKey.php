<?php

declare(strict_types=1);

namespace App\Domain\QuickBooks\OrderSync\Enums;

enum FixedRefKey: string
{
    case Department = 'department';
    case SalesClass = 'class';
    case DefaultTerms = 'default_terms';
}
