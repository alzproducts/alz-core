<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\Resolvers\RefundFailureReasonResolver;
use App\Application\OrderRefund\Services\RefundProgressService;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundStep;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordFailedRefundStepUseCase
{
    public function __construct(
        private StaffRefundRepositoryInterface $refunds,
        private RefundProgressService $progress,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function execute(string $staffRefundId, RefundStep $step, Throwable $failure, DateTimeImmutable $now): void
    {
        $this->logger->info('Recording failed refund step', ['staff_refund_id' => $staffRefundId, 'step' => $step->value]);

        $refund = $this->refunds->get($staffRefundId);
        if ($refund->has($step)) {
            return;
        }

        $this->progress->stepFailed($refund, $step, RefundFailureReasonResolver::resolve($failure), $now);
        $this->progress->continue($staffRefundId);

        $this->logger->info('Recorded failed refund step', ['exception' => $failure::class]);
    }
}
