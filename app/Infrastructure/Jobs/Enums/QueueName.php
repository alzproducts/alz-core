<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Enums;

enum QueueName: string
{
    case High = 'high';
    case Default = 'default';
    case Low = 'low';
    case Bulk = 'bulk';
    case Background = 'background';
}
