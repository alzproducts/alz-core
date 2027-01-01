<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\Resolvers;

use App\Domain\OrderRefund\Enums\RefundBlock;
use App\Domain\OrderRefund\Enums\RefundRoute;
use App\Domain\OrderRefund\ValueObjects\RefundableOrder;
use App\Domain\OrderRefund\ValueObjects\RefundDecision;
use App\Domain\OrderRefund\ValueObjects\RefundRequest;
use DateTimeImmutable;

final class RefundDecisionResolver
{
    public static function resolve(RefundableOrder $order, RefundRequest $request, DateTimeImmutable $now): RefundDecision
    {
        $sent = $order->refundTagged($request->tag);
        if ($sent !== null) {
            return RefundDecision::alreadyMade($sent->externalId);
        }

        if ($order->route() === RefundRoute::Manual) {
            return RefundDecision::blocked(RefundBlock::ManualPayment);
        }

        $dashboard = $order->dashboardRefundFor($request);

        return $dashboard === null
            ? self::withoutExistingRefund($order, $request, $now)
            : RefundDecision::alreadyMade($dashboard->externalId);
    }

    private static function withoutExistingRefund(RefundableOrder $order, RefundRequest $request, DateTimeImmutable $now): RefundDecision
    {
        return match (true) {
            $request->amount->isMoreThan($order->remaining()) => RefundDecision::blocked(RefundBlock::MoreThanRemains),
            $order->route() === RefundRoute::MatchOnly => RefundDecision::blocked(RefundBlock::RefundInDashboardFirst),
            $order->isTooOldForPayPal($now) => RefundDecision::blocked(RefundBlock::PayPalTooOld),
            default => RefundDecision::send(),
        };
    }
}
