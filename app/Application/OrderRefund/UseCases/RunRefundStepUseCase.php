<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\Services\RefundLinnworksStepService;
use App\Application\OrderRefund\Services\RefundProgressService;
use App\Application\OrderRefund\Services\RefundReceiptStepService;
use App\Application\OrderRefund\Services\RefundStatusStepService;
use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Enums\RefundStep;
use DateTimeImmutable;
use LogicException;
use Psr\Log\LoggerInterface;

/**
 * Runs one step after the ShopWired refund. Each step checks first whether its work is already done.
 */
final readonly class RunRefundStepUseCase
{
    public function __construct(
        private StaffRefundRepositoryInterface $refunds,
        private RefundLinnworksStepService $linnworks,
        private RefundStatusStepService $status,
        private RefundReceiptStepService $receipt,
        private RefundProgressService $progress,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AbstractDomainException
     * @throws DatabaseExceptionInterface
     */
    public function execute(string $staffRefundId, RefundStep $step, DateTimeImmutable $now): void
    {
        $this->logger->info('Running refund step', ['staff_refund_id' => $staffRefundId, 'step' => $step->value]);

        $refund = $this->refunds->get($staffRefundId);
        if ($refund->state !== RefundState::Made || $refund->has($step)) {
            return;
        }

        match ($step) {
            RefundStep::Linnworks => $this->linnworks->run($refund),
            RefundStep::Status => $this->status->run($refund),
            RefundStep::Receipt => $this->receipt->run($refund, $now),
            RefundStep::ShopWired => throw new LogicException('The ShopWired refund has its own job'),
        };
        $this->progress->stepDone($refund, $step, $now);

        $this->logger->info('Refund step finished');
    }
}
