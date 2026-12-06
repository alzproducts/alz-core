<?php

declare(strict_types=1);

namespace App\Application\Catalog\Enums;

enum ProductProfitReportPaymentType: string
{
    case Checkout = 'checkout';
    case Account = 'account';
    case All = 'all';

    public function orderPaymentType(): ?string
    {
        return match ($this) {
            self::Checkout => 'CHECKOUT',
            self::Account => 'ACCOUNT',
            self::All => null,
        };
    }
}
