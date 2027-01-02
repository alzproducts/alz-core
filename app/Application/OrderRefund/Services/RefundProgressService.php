<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Services;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\OrderRefund\FailedRefundRepositoryInterface;
use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Moves a refund on to its next step, or lists the step as failed and alerts staff.
 */
final readonly class RefundProgressService
{
    public function __construct(
        private DatabaseGatewayInterface $database,
        private StaffRefundRepositoryInterface $refunds,
        private FailedRefundRepositoryInterface $failures,
        private OrderRefundDispatcherInterface $dispatcher,
        private Dispatcher $events,
    ) {}

    /**
     * ShopWired shows the refund, so what it refunded replaces the amount asked for.
     *
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function shown(StaffRefundDTO $refund, OrderRefund $shown): void
    {
        $amount = PenceAmount::fromPounds($shown->value);
        $this->made($refund, $shown->externalId, $amount->isZero() ? $refund->amount : $amount);
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function made(StaffRefundDTO $refund, ?int $shopwiredRefundId, PenceAmount $amount): void
    {
        $nowMade = $this->database->transact(function () use ($refund, $shopwiredRefundId, $amount): bool {
            $this->failures->clear($refund->id, RefundStep::ShopWired);

            return $this->refunds->markMade($refund->id, $shopwiredRefundId, $amount);
        });

        if ($nowMade) {
            $this->continue($refund->id);
        }
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function stepDone(StaffRefundDTO $refund, RefundStep $step, DateTimeImmutable $now): void
    {
        $this->database->transact(function () use ($refund, $step, $now): void {
            $this->refunds->markStepDone($refund->id, $step, $now);
            $this->failures->clear($refund->id, $step);
        });

        $this->continue($refund->id);
    }

    /**
     * Queues the first later step that is neither done nor listed as failed.
     *
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function continue(string $staffRefundId): void
    {
        $refund = $this->refunds->get($staffRefundId);
        if ($refund->state !== RefundState::Made) {
            return;
        }

        $failed = $this->failures->stepsOf($staffRefundId);
        $next = \array_find(
            RefundStep::afterShopWired(),
            static fn(RefundStep $step): bool => ! $refund->has($step) && ! \in_array($step, $failed, true),
        );

        if ($next !== null) {
            $this->dispatcher->dispatchStep($staffRefundId, $next);
        }
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function notMade(StaffRefundDTO $refund, RefundState $outcome, string $reason, DateTimeImmutable $now): void
    {
        $listed = $this->database->transact(
            fn(): bool => $this->refunds->move($refund->id, $refund->state, $outcome)
                && $this->failures->record($refund->id, RefundStep::ShopWired, $reason, $now),
        );

        if ($listed) {
            $this->alert($refund, RefundStep::ShopWired, $reason, $now);
        }
    }

    /**
     * Linnworks shows the refund as made though alz-core did not make it, so nothing is left for staff to do.
     *
     * @throws DatabaseExceptionInterface
     */
    public function settledByHand(StaffRefundDTO $refund): void
    {
        $this->refunds->move($refund->id, $refund->state, RefundState::Refused);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function stepFailed(StaffRefundDTO $refund, RefundStep $step, string $reason, DateTimeImmutable $now): void
    {
        if ($this->failures->record($refund->id, $step, $reason, $now)) {
            $this->alert($refund, $step, $reason, $now);
        }
    }

    private function alert(StaffRefundDTO $refund, RefundStep $step, string $reason, DateTimeImmutable $now): void
    {
        $this->events->dispatch(new ManagerAlertEvent(
            title: 'Refund needs attention',
            message: "{$step->label()} failed for order {$refund->order->reference}: {$reason}",
            firedAt: $now,
            context: [
                'order_reference' => $refund->order->reference,
                'linnworks_refund_id' => $refund->tag->linnworksRefundId,
                'amount' => "£{$refund->amount->toDecimal()}",
                'step' => $step->value,
            ],
        ));
    }
}
