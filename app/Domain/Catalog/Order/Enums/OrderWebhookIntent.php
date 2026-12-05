<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\Enums;

enum OrderWebhookIntent
{
    case Sync;

    case StatusChanged;

    case RefundCreated;

    case RefundDeleted;

    case Deleted;
}
