<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

enum CreditTier: string
{
    case Tier1 = 'Credit - Tier 1';
    case Tier2 = 'Credit - Tier 2';
    case Tier3 = 'Credit - Tier 3';
}
