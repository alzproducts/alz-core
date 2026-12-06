<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\Exceptions;

use App\Domain\Exceptions\AbstractDomainException;
use App\Domain\Linnworks\Enums\PurchaseOrderStatus;
use Override;

final class InvalidPurchaseOrderStatusTransitionException extends AbstractDomainException
{
    public function __construct(
        public readonly PurchaseOrderStatus $from,
        public readonly PurchaseOrderStatus $to,
    ) {
        parent::__construct('Invalid purchase order status transition');
    }

    #[Override]
    public function context(): array
    {
        return ['from' => $this->from->value, 'to' => $this->to->value];
    }
}
