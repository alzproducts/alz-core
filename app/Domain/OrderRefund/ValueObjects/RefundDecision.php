<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\ValueObjects;

use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\OrderRefund\Enums\RefundAction;
use App\Domain\OrderRefund\Enums\RefundBlock;
use Webmozart\Assert\Assert;

final readonly class RefundDecision
{
    private function __construct(
        public RefundAction $action,
        public ?OrderRefund $made = null,
        public ?RefundBlock $block = null,
    ) {
        Assert::same($action === RefundAction::AlreadyMade, $made !== null, 'Only a made refund has its ShopWired refund');
        Assert::same($action === RefundAction::Blocked, $block !== null, 'Only a blocked refund has a block');
    }

    public static function send(): self
    {
        return new self(RefundAction::Send);
    }

    public static function alreadyMade(OrderRefund $made): self
    {
        return new self(RefundAction::AlreadyMade, made: $made);
    }

    public static function blocked(RefundBlock $block): self
    {
        return new self(RefundAction::Blocked, block: $block);
    }
}
