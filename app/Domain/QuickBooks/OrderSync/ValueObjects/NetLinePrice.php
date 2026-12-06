<?php

declare(strict_types=1);

namespace App\Domain\QuickBooks\OrderSync\ValueObjects;

use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use Webmozart\Assert\Assert;

final readonly class NetLinePrice
{
    public const int AMOUNT_SCALE = 2;

    private const int UNIT_PRICE_SCALE = 7;

    private function __construct(
        public DecimalMoney $unitPrice,
        public DecimalMoney $amount,
    ) {}

    public static function fromGross(
        DecimalMoney $unitPrice,
        DecimalMoney $unitPriceVat,
        SupportedVatRate $rate,
        int $quantity,
    ): self {
        Assert::greaterThan($quantity, 0, 'Line quantity must be positive');

        $netUnitPrice = $unitPrice
            ->plus($unitPriceVat)
            ->dividedBy($rate->multiplier()->toString())
            ->round(self::UNIT_PRICE_SCALE);

        return new self($netUnitPrice, $netUnitPrice->times($quantity)->round(self::AMOUNT_SCALE));
    }
}
