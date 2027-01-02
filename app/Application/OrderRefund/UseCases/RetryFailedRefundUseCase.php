<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\OrderRefund\FailedRefundRepositoryInterface;
use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\FailedRefundDTO;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundStep;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Queues only the failed step again. The ShopWired step reads the order first and sends only when the refund is not on it.
 */
final readonly class RetryFailedRefundUseCase
{
    public function __construct(
        private FailedRefundRepositoryInterface $failures,
        private StaffRefundRepositoryInterface $refunds,
        private LinnworksRefundClientInterface $linnworks,
        private OrderRefundDispatcherInterface $dispatcher,
        private DatabaseGatewayInterface $database,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function execute(string $failedRefundId, DateTimeImmutable $now): void
    {
        $this->logger->info('Retrying failed refund', ['failed_refund_id' => $failedRefundId]);

        $failure = $this->failures->get($failedRefundId);
        if ($failure->step === RefundStep::ShopWired) {
            $this->sendAgain($failure, $now);
        } else {
            $this->failures->clear($failure->refund->id, $failure->step);
            $this->dispatcher->dispatchStep($failure->refund->id, $failure->step);
        }

        $this->logger->info('Failed refund queued again', ['staff_refund_id' => $failure->refund->id, 'step' => $failure->step->value]);
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    private function sendAgain(FailedRefundDTO $failure, DateTimeImmutable $now): void
    {
        $refund = $failure->refund;
        // intentional: staff may have corrected the amount in Linnworks, and their retry agrees to what it says now.
        $amount = $this->linnworks->find($refund->tag->linnworksRefundId)?->amount() ?? $refund->amount;

        $queued = $this->database->transact(function () use ($refund, $amount, $now): bool {
            $this->failures->clear($refund->id, RefundStep::ShopWired);

            return $this->refunds->queueAgain($refund->id, $amount, $now);
        });

        if ($queued) {
            $this->dispatcher->dispatchSend($refund->id);
        }
    }
}
