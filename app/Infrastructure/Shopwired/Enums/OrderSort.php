<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Enums;

/**
 * @see https://shopwired.readme.io/reference/listorders
 */
enum OrderSort: string
{
    case Date = 'date';
    case DateDesc = 'date_desc';
}
