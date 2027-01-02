<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Enums;

use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;

enum RefundRoute: string
{
    case Send = 'send';
    case MatchOnly = 'match_only';
    case Manual = 'manual';

    public static function forPaymentMethod(?RawPaymentMethod $method): self
    {
        return match ($method) {
            RawPaymentMethod::PayPal,
            RawPaymentMethod::OpayoHosted,
            RawPaymentMethod::OpayoDirect,
            RawPaymentMethod::OpayoForm,
            RawPaymentMethod::SagepayDirect,
            RawPaymentMethod::SagepayForm,
            RawPaymentMethod::SagepayHosted => self::Send,
            RawPaymentMethod::ShopWiredPayments => self::MatchOnly,
            RawPaymentMethod::AdminOrder,
            RawPaymentMethod::Credit,
            RawPaymentMethod::Offline,
            RawPaymentMethod::EBay,
            null => self::Manual,
        };
    }
}
