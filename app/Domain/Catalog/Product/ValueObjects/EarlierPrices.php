<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\Money;

/**
 * The price each SKU had when a change to it was queued, so that a late run can tell a newer price from the one it set out to change.
 */
final readonly class EarlierPrices
{
    /**
     * @param array<string, Money|null> $bySku
     */
    public function __construct(private array $bySku) {}

    /**
     * @param list<Money> $ownPrices the prices the queued change itself may already have put in place, which are not newer ones
     */
    public function hasNewerPrice(Sku $sku, ?Money $current, array $ownPrices): bool
    {
        if (! \array_key_exists($sku->value, $this->bySku)) {
            return false;
        }

        return \array_all(
            [$this->bySku[$sku->value], ...$ownPrices],
            static fn(?Money $known): bool => ! self::same($known, $current),
        );
    }

    private static function same(?Money $a, ?Money $b): bool
    {
        if ($a === null || $b === null) {
            return ($a ?? $b)?->isZero() ?? true;
        }

        return $a->amountEquals($b);
    }
}
