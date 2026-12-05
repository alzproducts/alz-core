<?php

declare(strict_types=1);

namespace App\Domain\CustomerService\Enums;

enum ConversationInitiator: string
{
    case Customer = 'customer';

    case Agent = 'agent';
}
