<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Application\OrderRefund\DTOs\RefundOrderDTO;
use App\Application\OrderRefund\DTOs\RefundOrderRatesDTO;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Guid;

interface RefundOrderQueryRepositoryInterface
{
    /**
     * @param list<Guid> $linnworksOrderIds
     *
     * @return array<string, RefundOrderDTO> by lower-case Linnworks order ID; an order with no ShopWired match is left out
     *
     * @throws DatabaseExceptionInterface
     */
    public function shopwiredOrders(array $linnworksOrderIds): array;

    /**
     * @return int|null null when no stored order has the status
     *
     * @throws DatabaseExceptionInterface
     */
    public function statusId(OrderStatusType $status): ?int;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function rates(Guid $linnworksOrderId): RefundOrderRatesDTO;
}
