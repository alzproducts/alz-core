<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\View\ValueObjects;

use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

final readonly class OrderView
{
    public IntId $id;

    public Money $total;

    public function __construct(
        int $externalId,
        public int $reference,
        public DateTimeImmutable $placedAt,
        string $total,
        public OrderStatus $status,
        public OrderCustomerSummary $customer,
    ) {
        $this->id = IntId::from($externalId);
        $this->total = Money::inclusiveFromString($total);
    }
}
