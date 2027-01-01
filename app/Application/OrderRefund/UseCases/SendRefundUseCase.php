<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\ShopwiredRefundClientInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Application\OrderRefund\Services\RefundAssessmentService;
use App\Application\OrderRefund\Services\RefundProgressService;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundAction;
use App\Domain\OrderRefund\Enums\RefundBlock;
use App\Domain\OrderRefund\Enums\RefundSendOutcome;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\ValueObjects\RefundDecision;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends one queued refund to ShopWired, at most once. The row is saved as sending before the request leaves, so a
 * refund whose answer is lost is looked up in ShopWired and never sent again by itself.
 */
final readonly class SendRefundUseCase
{
    private const int GIVE_UP_AFTER_SECONDS = 3600;

    private const string COULD_NOT_CHECK = 'The checks before sending kept failing for an hour, so the refund was not sent.';

    private const string REFUSED = 'ShopWired refused the refund.';

    public function __construct(
        private StaffRefundRepositoryInterface $refunds,
        private RefundAssessmentService $assessment,
        private ShopwiredRefundClientInterface $shopwired,
        private RefundProgressService $progress,
        private OrderRefundDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     * @throws Throwable
     */
    public function execute(string $staffRefundId, DateTimeImmutable $now): void
    {
        $this->logger->info('Sending refund', ['staff_refund_id' => $staffRefundId]);

        if (! $this->refunds->claim($staffRefundId, $now)) {
            $this->logger->info('Refund not sent: it is not queued, or another refund on the order is under way', ['staff_refund_id' => $staffRefundId]);

            return;
        }

        $refund = $this->refunds->get($staffRefundId);
        $decision = $this->decide($refund, $now);

        $this->act($refund, $decision, $now);

        $this->logger->info('Refund handled', ['staff_refund_id' => $staffRefundId, 'action' => $decision->action->value]);
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    private function act(StaffRefundDTO $refund, RefundDecision $decision, DateTimeImmutable $now): void
    {
        match (true) {
            $decision->made !== null => $this->progress->shown($refund, $decision->made),
            $decision->block === RefundBlock::AlreadyActioned => $this->progress->settledByHand($refund),
            $decision->block !== null => $this->progress->notMade($refund, RefundState::Refused, $decision->block->message(), $now),
            default => $this->send($refund, $now),
        };
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     * @throws Throwable
     */
    private function decide(StaffRefundDTO $refund, DateTimeImmutable $now): RefundDecision
    {
        try {
            $assessment = $this->assessment->assess($refund->tag, $refund->linnworksOrderId, $refund->order->externalId, $now);
        } catch (Throwable $e) {
            $this->returnToQueue($refund, $now);

            throw $e;
        }

        return $assessment->decision->action === RefundAction::Send && $assessment->amount?->pence !== $refund->amount->pence
            ? RefundDecision::blocked(RefundBlock::AmountChanged)
            : $assessment->decision;
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws AbstractApiException
     */
    private function send(StaffRefundDTO $refund, DateTimeImmutable $now): void
    {
        $result = $this->shopwired->createRefund($refund->order->externalId, $refund->amount, $refund->tag);

        match ($result->outcome) {
            RefundSendOutcome::Made => $this->progress->made($refund, $result->shopwiredRefundId, $refund->amount),
            RefundSendOutcome::Refused => $this->progress->notMade($refund, RefundState::Refused, $result->reason ?? self::REFUSED, $now),
            RefundSendOutcome::NotSent => $this->returnToQueue($refund, $now),
            RefundSendOutcome::Unconfirmed => $this->lookUp($refund, $now),
        };
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    private function lookUp(StaffRefundDTO $refund, DateTimeImmutable $now): void
    {
        if ($this->refunds->markUnconfirmed($refund->id, $now)) {
            $this->dispatcher->dispatchLook($refund->id);
        }
    }

    /**
     * Only for a refund that was certainly not sent. The sweep sends it again.
     *
     * @throws DatabaseExceptionInterface
     */
    private function returnToQueue(StaffRefundDTO $refund, DateTimeImmutable $now): void
    {
        if ($now->getTimestamp() - $refund->queuedAt->getTimestamp() > self::GIVE_UP_AFTER_SECONDS) {
            $this->progress->notMade($refund, RefundState::Refused, self::COULD_NOT_CHECK, $now);

            return;
        }

        $this->refunds->release($refund->id);
    }
}
