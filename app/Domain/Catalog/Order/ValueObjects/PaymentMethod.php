<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

enum PaymentMethod: string
{
    case Admin = 'admin';
    case PayPal = 'paypal';
    case Credit = 'credit';
    case Card = 'card';
    case Unknown = 'unknown';
}
