<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\ValueObjects\IntId;

/**
 * The refund an `order.refund.deleted` webhook names, with its parent order read from the
 * payload body: the envelope's `subjectId` is the refund ID, not the order ID.
 */
final readonly class WebhookOrderRefundDeletedDTO
{
    public function __construct(
        public IntId $orderId,
        public IntId $refundExternalId,
    ) {}
}
