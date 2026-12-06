<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

enum OrderStatusType: string
{
    case NotPaid = 'Not Paid';
    case PartPaid = 'Part Paid';
    case Paid = 'Paid';
    case Cancelled = 'Cancelled';
    case Dispatched = 'Dispatched';
    case Completed = 'Completed';
    case PartRefunded = 'Part Refunded';
    case Refunded = 'Refunded';
    case AwaitingPayment = 'Awaiting Payment';
    case Outstanding = 'Outstanding';
    case Preorder = 'Preorder';
    case Overdue = 'Overdue';
    case Processing = 'Processing';
    case Received = 'Received';
}
