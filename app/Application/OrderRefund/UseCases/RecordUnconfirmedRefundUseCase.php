<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * For a refund whose sending job died: ShopWired may have it, so it is looked up and not sent again.
 */
final readonly class RecordUnconfirmedRefundUseCase
{
    public function __construct(
        private StaffRefundRepositoryInterface $refunds,
        private OrderRefundDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(string $staffRefundId, DateTimeImmutable $now): void
    {
        $this->logger->info('Recording a refund whose sending job died', ['staff_refund_id' => $staffRefundId]);

        $unconfirmed = $this->refunds->markUnconfirmed($staffRefundId, $now);
        if ($unconfirmed) {
            $this->dispatcher->dispatchLook($staffRefundId);
        }

        $this->logger->info('Recorded refund', ['unconfirmed' => $unconfirmed]);
    }
}
