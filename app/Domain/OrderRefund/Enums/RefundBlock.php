<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Enums;

enum RefundBlock: string
{
    case OrderNotMatched = 'order_not_matched';
    case NotInLinnworks = 'not_in_linnworks';
    case AlreadyActioned = 'already_actioned';
    case AmountUnclear = 'amount_unclear';
    case AmountChanged = 'amount_changed';
    case ManualPayment = 'manual_payment';
    case RefundInDashboardFirst = 'refund_in_dashboard_first';
    case PayPalTooOld = 'paypal_too_old';
    case MoreThanRemains = 'more_than_remains';

    public function message(): string
    {
        return match ($this) {
            self::OrderNotMatched => 'No ShopWired order matches this Linnworks order. Refund it by hand.',
            self::NotInLinnworks => 'Linnworks no longer has this refund.',
            self::AlreadyActioned => 'Linnworks shows this refund as already made.',
            self::AmountUnclear => 'The refund lines in Linnworks do not add up to one amount above zero.',
            self::AmountChanged => 'The refund in Linnworks changed after it was started. Check it, then retry.',
            self::ManualPayment => 'Orders paid on account, by admin or offline are refunded by hand.',
            self::RefundInDashboardFirst => 'Refund this order in the ShopWired dashboard first, then retry.',
            self::PayPalTooOld => 'PayPal refuses refunds this long after the order. Refund it by hand.',
            self::MoreThanRemains => 'The refund is more than what remains on the order.',
        };
    }
}
