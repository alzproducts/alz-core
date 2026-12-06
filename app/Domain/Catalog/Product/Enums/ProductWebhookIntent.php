<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

enum ProductWebhookIntent
{
    case Sync;

    case StockChanged;

    case Deleted;
}
