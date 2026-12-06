<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class OrderShipping
{
    public function __construct(
        public ?int $id,
        public ?string $name,
        public float $chargeNet,
        public float $vatRatePercent,
    ) {
        Assert::greaterThanEq($chargeNet, 0, 'Shipping charge cannot be negative');
        Assert::greaterThanEq($vatRatePercent, 0, 'VAT rate cannot be negative');
    }
}
