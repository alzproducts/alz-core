<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Enums;

enum SourceOrderDefect: string
{
    case PaymentMethodMissing = 'payment_method_missing';
    case SkuMissing = 'sku_missing';
    case VatRateInvalid = 'vat_rate_invalid';
    case QuantityInvalid = 'quantity_invalid';
}
