<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EarlierPrices::class)]
final class EarlierPricesTest extends TestCase
{
    /**
     * @param array<string, float|null> $earlier
     */
    #[Test]
    #[DataProvider('prices')]
    public function only_a_price_that_is_neither_the_earlier_one_nor_the_changes_own_is_newer(array $earlier, ?float $current, float $own, bool $newer): void
    {
        $prices = new EarlierPrices(\array_map(self::money(...), $earlier));

        self::assertSame($newer, $prices->hasNewerPrice(Sku::fromTrusted('A'), self::money($current), [Money::exclusive($own)]));
    }

    /**
     * @return iterable<string, array{array<string, float|null>, float|null, float, bool}>
     */
    public static function prices(): iterable
    {
        yield 'changed since to something else' => [['A' => 4.0], 6.0, 5.0, true];
        yield 'unchanged since' => [['A' => 4.0], 4.0, 5.0, false];
        yield 'already the price of this change' => [['A' => 4.0], 5.0, 5.0, false];
        yield 'one penny apart' => [['A' => 4.0], 4.01, 5.0, true];
        yield 'set since, where there was none' => [['A' => null], 6.0, 5.0, true];
        yield 'still none' => [['A' => null], null, 5.0, false];
        yield 'removed since' => [['A' => 4.0], null, 5.0, true];
        yield 'none counts as the zero of this change' => [['A' => 4.0], null, 0.0, false];
        yield 'SKU not seen at queueing' => [['B' => 4.0], 6.0, 5.0, false];
    }

    private static function money(?float $net): ?Money
    {
        return $net === null ? null : Money::exclusive($net);
    }
}
