<?php

declare(strict_types=1);

namespace App\Domain\CustomerService\Enums;

enum ConversationStatus: string
{
    case Active = 'active';

    case Pending = 'pending';

    case Closed = 'closed';
}
