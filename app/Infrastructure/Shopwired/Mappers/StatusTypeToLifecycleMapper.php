<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Mappers;

use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;

final class StatusTypeToLifecycleMapper
{
    public static function toLifecycle(OrderStatusType $statusType): OrderLifecycleStatus
    {
        return match ($statusType) {
            OrderStatusType::Cancelled => OrderLifecycleStatus::Cancelled,
            OrderStatusType::Refunded => OrderLifecycleStatus::Refunded,
            OrderStatusType::PartRefunded => OrderLifecycleStatus::PartRefunded,

            OrderStatusType::Dispatched,
            OrderStatusType::Completed => OrderLifecycleStatus::Dispatched,

            OrderStatusType::NotPaid,
            OrderStatusType::PartPaid,
            OrderStatusType::Paid,
            OrderStatusType::AwaitingPayment,
            OrderStatusType::Outstanding,
            OrderStatusType::Preorder,
            OrderStatusType::Overdue,
            OrderStatusType::Processing,
            OrderStatusType::Received => OrderLifecycleStatus::Processing,
        };
    }
}
