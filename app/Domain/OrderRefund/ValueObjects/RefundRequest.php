<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class RefundRequest
{
    /**
     * @param list<int> $claimedRefundIds ShopWired refunds already tied to a Linnworks refund
     * @param int $settledElsewhere refunds of this amount that Linnworks shows as made without alz-core
     */
    public function __construct(
        public RefundTag $tag,
        public PenceAmount $amount,
        public array $claimedRefundIds,
        public int $settledElsewhere,
    ) {
        Assert::greaterThan($amount->pence, 0, 'A refund must be above zero');
        Assert::greaterThanEq($settledElsewhere, 0, 'A count cannot be negative');
    }
}
