<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\Results\PendingRefundResult;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class ListBookedRefundsUseCase
{
    public function __construct(
        private LinnworksRefundClientInterface $linnworks,
        private RefundOrderQueryRepositoryInterface $orders,
        private StaffRefundRepositoryInterface $refunds,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<PendingRefundResult>
     *
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function execute(): array
    {
        $this->logger->info('Listing refunds booked in Linnworks');

        $booked = $this->linnworks->booked();
        $orders = $this->orders->shopwiredOrders(\array_map(static fn(LinnworksRefundDTO $refund): Guid => $refund->orderId, $booked));
        $started = $this->refunds->byLinnworksIds(\array_map(static fn(LinnworksRefundDTO $refund): int => $refund->id, $booked));

        return \array_map(
            static fn(LinnworksRefundDTO $refund): PendingRefundResult => new PendingRefundResult(
                $refund,
                $orders[\mb_strtolower($refund->orderId->value)] ?? null,
                $started[$refund->id] ?? null,
            ),
            $booked,
        );
    }
}
