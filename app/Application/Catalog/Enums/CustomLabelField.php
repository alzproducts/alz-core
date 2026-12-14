<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

enum CustomLabelField: string
{
    case CreditTier = 'custom_label_0';
    case MarginTier = 'custom_label_1';
    case AdsExclude = 'custom_label_3';
    case BestSellers = 'custom_label_4';
}
