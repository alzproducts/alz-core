<?php

declare(strict_types=1);

namespace App\Domain\QuickBooks\OrderSync\Enums;

use App\Domain\Catalog\Order\ValueObjects\PaymentType;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;

enum DocType: string
{
    case Invoice = 'invoice';
    case SalesReceipt = 'sales_receipt';

    /**
     * intentional: Credit takes the invoice path although the Zap posts nothing for it.
     */
    public static function forPaymentMethod(RawPaymentMethod $method): self
    {
        return match ($method->paymentType()) {
            PaymentType::Account => self::Invoice,
            PaymentType::Checkout => self::SalesReceipt,
        };
    }
}
