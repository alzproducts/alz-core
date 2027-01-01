<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\Services\RefundProgressService;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\ValueObjects\RefundTag;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

/**
 * ShopWired's own notice of a refund proves it was made, however the refund looked here.
 */
final readonly class ConfirmRefundFromShopwiredUseCase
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
    public function execute(IntId $orderId, OrderRefund $shopwiredRefund): void
    {
        $this->logger->info('Matching a ShopWired refund to a staff refund', ['order_id' => $orderId->value, 'refund_id' => $shopwiredRefund->externalId]);

        $tag = RefundTag::fromRefundName($shopwiredRefund->name);
        $refund = $tag === null ? null : $this->refunds->byLinnworksIds([$tag->linnworksRefundId])[$tag->linnworksRefundId] ?? null;
        if ($refund === null || $refund->order->externalId !== $orderId->value) {
            return;
        }

        $this->progress->made($refund, $shopwiredRefund->externalId);

        $this->logger->info('Staff refund confirmed by ShopWired', ['staff_refund_id' => $refund->id]);
    }
}
