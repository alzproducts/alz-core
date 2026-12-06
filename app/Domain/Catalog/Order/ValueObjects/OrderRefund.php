<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class OrderRefund
{
    public function __construct(
        public int $externalId,
        public string $name,
        public float $value,
        public DateTimeImmutable $createdAt,
    ) {
        Assert::greaterThanEq($value, 0, 'Refund value cannot be negative');
    }
}
