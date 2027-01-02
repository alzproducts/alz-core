<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\Results\RefundPreviewResult;
use App\Application\OrderRefund\Services\RefundAssessmentService;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\ValueObjects\RefundTag;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class PreviewRefundUseCase
{
    public function __construct(
        private LinnworksRefundClientInterface $linnworks,
        private RefundOrderQueryRepositoryInterface $orders,
        private StaffRefundRepositoryInterface $refunds,
        private RefundAssessmentService $assessment,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function execute(int $linnworksRefundId, DateTimeImmutable $now): RefundPreviewResult
    {
        $this->logger->info('Previewing refund', ['linnworks_refund_id' => $linnworksRefundId]);

        $refund = $this->linnworks->find($linnworksRefundId)
            ?? throw new ResourceNotFoundException('Linnworks', 'Refund', $linnworksRefundId);
        $order = $this->orders->shopwiredOrders([$refund->orderId])[\mb_strtolower($refund->orderId->value)] ?? null;

        return new RefundPreviewResult(
            refund: $refund,
            order: $order,
            assessment: $order === null ? null : $this->assessment->assess(new RefundTag($refund->id), $refund->orderId, $order->externalId, $now),
            started: $this->refunds->byLinnworksIds([$refund->id])[$refund->id] ?? null,
        );
    }
}
