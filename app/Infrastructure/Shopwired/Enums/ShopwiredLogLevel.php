<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Enums;

enum ShopwiredLogLevel: string
{
    case Info = 'info';
    case Debug = 'debug';
}
