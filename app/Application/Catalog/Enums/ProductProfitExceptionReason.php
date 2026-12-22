<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

/**
 * Why a sale line's cost is missing or may be incomplete. An uncosted line has exactly one of the first four;
 * UnclassifiedRelatedOrder can stand alone or beside one of them.
 */
enum ProductProfitExceptionReason: string
{
    case NoLinnworksOrder = 'no_linnworks_order';
    case NoMatchingLine = 'no_matching_line';
    case NoCost = 'no_cost';
    case CustomProduct = 'custom_product';
    case UnclassifiedRelatedOrder = 'unclassified_related_order';
}
