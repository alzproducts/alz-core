<?php

declare(strict_types=1);

namespace App\Domain\CustomerService\Enums;

enum ConversationType: string
{
    case Email = 'email';

    case Phone = 'phone';

    case Chat = 'chat';
}
