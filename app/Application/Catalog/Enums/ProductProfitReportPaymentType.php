<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

use App\Domain\Catalog\Order\ValueObjects\PaymentType;

enum ProductProfitReportPaymentType: string
{
    case Checkout = 'checkout';
    case Account = 'account';
    case All = 'all';

    public function orderPaymentType(): ?PaymentType
    {
        return match ($this) {
            self::Checkout => PaymentType::Checkout,
            self::Account => PaymentType::Account,
            self::All => null,
        };
    }
}
