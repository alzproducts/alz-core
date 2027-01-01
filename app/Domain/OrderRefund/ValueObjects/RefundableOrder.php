<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\ValueObjects;

use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use App\Domain\OrderRefund\Enums\RefundRoute;
use DateTimeImmutable;
use Webmozart\Assert\Assert;

/**
 * A ShopWired order read with its refunds.
 */
final readonly class RefundableOrder
{
    private const int PAYPAL_REFUND_DAYS = 180;

    /** @var list<OrderRefund> oldest first */
    private array $refunds;

    public PenceAmount $total;

    public function __construct(
        private Order $order,
    ) {
        Assert::notNull($order->refunds, 'The order was read without its refunds');
        $refunds = \array_values($order->refunds);
        \usort($refunds, static fn(OrderRefund $a, OrderRefund $b): int => [$a->createdAt, $a->externalId] <=> [$b->createdAt, $b->externalId]);
        $this->refunds = $refunds;
        $this->total = PenceAmount::fromPounds($order->totalGross);
    }

    public function route(): RefundRoute
    {
        return RefundRoute::forPaymentMethod($this->order->rawPaymentMethod);
    }

    public function paymentMethod(): ?RawPaymentMethod
    {
        return $this->order->rawPaymentMethod;
    }

    public function statusName(): OrderStatusType
    {
        return $this->order->status->name;
    }

    public function refunded(): PenceAmount
    {
        return \array_reduce(
            $this->refunds,
            static fn(PenceAmount $sum, OrderRefund $refund): PenceAmount => $sum->plus(PenceAmount::fromPounds($refund->value)),
            PenceAmount::fromPence(0),
        );
    }

    public function remaining(): PenceAmount
    {
        return $this->total->less($this->refunded());
    }

    public function refundedStatus(): OrderStatusType
    {
        return $this->total->isMoreThan($this->refunded()) ? OrderStatusType::PartRefunded : OrderStatusType::Refunded;
    }

    public function isTooOldForPayPal(DateTimeImmutable $now): bool
    {
        return $this->order->rawPaymentMethod === RawPaymentMethod::PayPal
            && $this->order->orderPlacedAt->diff($now)->days >= self::PAYPAL_REFUND_DAYS;
    }

    public function shows(RefundTag $tag, ?int $shopwiredRefundId): bool
    {
        return \array_any(
            $this->refunds,
            static fn(OrderRefund $refund): bool => $refund->externalId === $shopwiredRefundId || $tag->isOn($refund->name),
        );
    }

    public function refundTagged(RefundTag $tag): ?OrderRefund
    {
        return \array_find($this->refunds, static fn(OrderRefund $refund): bool => $tag->isOn($refund->name));
    }

    /**
     * A refund staff made in the ShopWired dashboard for this amount. The oldest ones are the ones settled elsewhere.
     */
    public function dashboardRefundFor(RefundRequest $request): ?OrderRefund
    {
        $unclaimed = \array_values(\array_filter(
            $this->refunds,
            static fn(OrderRefund $refund): bool => PenceAmount::fromPounds($refund->value)->pence === $request->amount->pence
                && RefundTag::fromRefundName($refund->name) === null
                && ! \in_array($refund->externalId, $request->claimedRefundIds, true),
        ));

        return $unclaimed[$request->settledElsewhere] ?? null;
    }
}
