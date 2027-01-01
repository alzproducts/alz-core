<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Services;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\ShopwiredRefundClientInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\DTOs\RefundAssessmentDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundBlock;
use App\Domain\OrderRefund\Resolvers\RefundDecisionResolver;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\OrderRefund\ValueObjects\RefundDecision;
use App\Domain\OrderRefund\ValueObjects\RefundRequest;
use App\Domain\OrderRefund\ValueObjects\RefundTag;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

/**
 * Decides from live ShopWired and Linnworks reads whether a refund may be sent.
 */
final readonly class RefundAssessmentService
{
    public function __construct(
        private ShopwiredRefundClientInterface $shopwired,
        private LinnworksRefundClientInterface $linnworks,
        private StaffRefundRepositoryInterface $refunds,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function assess(RefundTag $tag, Guid $linnworksOrderId, int $orderExternalId, DateTimeImmutable $now): RefundAssessmentDTO
    {
        $booked = $this->linnworks->onOrder($linnworksOrderId);
        $refund = \array_find($booked, static fn(LinnworksRefundDTO $refund): bool => $refund->id === $tag->linnworksRefundId);
        $order = $this->shopwired->readOrder($orderExternalId);
        $sent = $order->refundTagged($tag);
        $amount = $refund?->amount();

        $decision = match (true) {
            $sent !== null => RefundDecision::alreadyMade($sent->externalId),
            $refund === null => RefundDecision::blocked(RefundBlock::NotInLinnworks),
            $refund->actioned => RefundDecision::blocked(RefundBlock::AlreadyActioned),
            $amount === null => RefundDecision::blocked(RefundBlock::AmountUnclear),
            default => RefundDecisionResolver::resolve($order, $this->request($tag, $amount, $booked, $orderExternalId), $now),
        };

        return new RefundAssessmentDTO($order, $amount, $decision);
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function findSent(StaffRefundDTO $refund): ?int
    {
        return $this->shopwired->readOrder($refund->order->externalId)->refundTagged($refund->tag)?->externalId;
    }

    /**
     * @param list<LinnworksRefundDTO> $booked
     *
     * @throws DatabaseExceptionInterface
     */
    private function request(RefundTag $tag, PenceAmount $amount, array $booked, int $orderExternalId): RefundRequest
    {
        $started = $this->refunds->onOrder($orderExternalId);
        $startedIds = \array_map(static fn(StaffRefundDTO $refund): int => $refund->tag->linnworksRefundId, $started);
        $claimed = \array_map(static fn(StaffRefundDTO $refund): ?int => $refund->shopwiredRefundId, $started);

        $madeElsewhere = \array_filter($booked, static fn(LinnworksRefundDTO $refund): bool => $refund->actioned
            && $refund->amount()?->pence === $amount->pence
            && ! \in_array($refund->id, $startedIds, true));

        return new RefundRequest(
            $tag,
            $amount,
            \array_values(\array_filter($claimed, static fn(?int $id): bool => $id !== null)),
            \count($madeElsewhere),
        );
    }
}
