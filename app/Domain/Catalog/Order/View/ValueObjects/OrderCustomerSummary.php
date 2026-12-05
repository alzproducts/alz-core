<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\View\ValueObjects;

final readonly class OrderCustomerSummary
{
    public function __construct(
        public string $email,
        public string $fullName,
    ) {}
}
