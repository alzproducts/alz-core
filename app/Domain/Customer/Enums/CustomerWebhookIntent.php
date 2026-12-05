<?php

declare(strict_types=1);

namespace App\Domain\Customer\Enums;

enum CustomerWebhookIntent
{
    case Sync;

    case Deleted;
}
