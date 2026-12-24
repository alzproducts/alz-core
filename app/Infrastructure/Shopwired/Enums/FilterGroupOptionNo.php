<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Enums;

enum FilterGroupOptionNo: int
{
    case VatRelief = 2;
    case Availability = 11;
    case Offers = 14;
    case CustomerRating = 15;
    case ShippingOffers = 20;
    case ShippingOptions = 25;
}
