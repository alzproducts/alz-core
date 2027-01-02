<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Services;

use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\Contracts\OrderRefund\ShopwiredRefundClientInterface;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;

final readonly class RefundStatusStepService
{
    public function __construct(
        private ShopwiredRefundClientInterface $shopwired,
        private RefundOrderQueryRepositoryInterface $orders,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     * @throws ValidationFailedException
     */
    public function run(StaffRefundDTO $refund): void
    {
        $order = $this->shopwired->readOrder($refund->order->externalId);
        if (! $order->shows($refund->tag, $refund->shopwiredRefundId)) {
            throw new ValidationFailedException('ShopWired does not show the refund on the order, so its status was left alone.');
        }

        $status = $order->refundedStatus();
        // intentional: ShopWired emails the customer on every status request, so an order already there is left alone.
        if ($order->statusName() === $status) {
            return;
        }

        $statusId = $this->orders->statusId($status)
            ?? throw new ValidationFailedException("No stored order has the ShopWired status {$status->value}, so its ID is unknown.");

        $this->shopwired->setStatus($refund->order->externalId, $statusId);
    }
}
