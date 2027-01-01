<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\NewStaffRefundDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\OrderRefund\Enums\RefundBlock;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class StartRefundUseCase
{
    public function __construct(
        private LinnworksRefundClientInterface $linnworks,
        private RefundOrderQueryRepositoryInterface $orders,
        private StaffRefundRepositoryInterface $refunds,
        private OrderRefundDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * Queues the refund. Starting one that was started before changes nothing and returns it as it stands.
     *
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     * @throws ValidationFailedException
     */
    public function execute(int $linnworksRefundId, DateTimeImmutable $now): StaffRefundDTO
    {
        $this->logger->info('Starting refund', ['linnworks_refund_id' => $linnworksRefundId]);

        $started = $this->started($linnworksRefundId);
        if ($started !== null) {
            return $started;
        }

        $isNew = $this->refunds->start($this->newRefund($linnworksRefundId, $now));
        $refund = $this->started($linnworksRefundId) ?? throw new RecordNotFoundException('StaffRefund', $linnworksRefundId);
        if ($isNew) {
            $this->dispatcher->dispatchSend($refund->id);
        }

        $this->logger->info('Refund queued', ['staff_refund_id' => $refund->id, 'new' => $isNew]);

        return $refund;
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    private function started(int $linnworksRefundId): ?StaffRefundDTO
    {
        return $this->refunds->byLinnworksIds([$linnworksRefundId])[$linnworksRefundId] ?? null;
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     * @throws ValidationFailedException
     */
    private function newRefund(int $linnworksRefundId, DateTimeImmutable $now): NewStaffRefundDTO
    {
        $booked = $this->linnworks->find($linnworksRefundId) ?? throw self::blocked(RefundBlock::NotInLinnworks);
        if ($booked->actioned) {
            throw self::blocked(RefundBlock::AlreadyActioned);
        }

        return new NewStaffRefundDTO(
            linnworksRefundId: $booked->id,
            linnworksOrderId: $booked->orderId,
            order: $this->orders->shopwiredOrders([$booked->orderId])[\mb_strtolower($booked->orderId->value)] ?? throw self::blocked(RefundBlock::OrderNotMatched),
            amount: $booked->amount() ?? throw self::blocked(RefundBlock::AmountUnclear),
            queuedAt: $now,
        );
    }

    private static function blocked(RefundBlock $block): ValidationFailedException
    {
        return new ValidationFailedException($block->message());
    }
}
