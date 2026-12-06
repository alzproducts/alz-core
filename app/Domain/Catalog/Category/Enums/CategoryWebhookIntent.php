<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Category\Enums;

enum CategoryWebhookIntent
{
    case Sync;

    case Deleted;
}
