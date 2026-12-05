<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Brand\Enums;

enum BrandWebhookIntent
{
    case Sync;

    case Deleted;
}
