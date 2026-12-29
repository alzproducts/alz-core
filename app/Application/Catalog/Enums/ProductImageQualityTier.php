<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

/** The database works the tier out from a master's longest side. */
enum ProductImageQualityTier: string
{
    case Good = 'good';
    case Acceptable = 'acceptable';
    case Poor = 'poor';
}
