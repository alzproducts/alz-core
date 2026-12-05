<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Enums;

enum OrderQueryMode
{
    case Filtered;
    case Raw;
}
