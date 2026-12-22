<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\CustomerDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\DocumentCoreDTO;
use App\Application\QuickBooks\OrderSync\DTOs\GoodsLineDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\ShippingLineDraftDTO;
use App\Application\QuickBooks\OrderSync\DTOs\SourceOrderTotalsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\StructuredAddressDTO;
use App\Application\QuickBooks\OrderSync\Resolvers\OrderTotalsResolver;
use App\Domain\Catalog\Order\ValueObjects\OrderLifecycleStatus;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\QuickBooks\OrderSync\Enums\TaxKey;
use DateTimeImmutable;
use Eris\Generator;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

#[CoversNothing]
final class OrderTotalsProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function the_expected_total_is_the_sum_of_each_line_with_its_own_rounded_vat(): void
    {
        $this->property(self::assertTotalIsTheSumOfLines(...), ...self::documents());
    }

    #[Test]
    public function the_expected_total_does_not_depend_on_line_order(): void
    {
        $this->property(self::assertTotalIgnoresLineOrder(...), ...self::documents());
    }

    #[Test]
    public function the_shopwired_total_is_the_exact_sum_rounded_half_up_to_pence(): void
    {
        $this->property(
            static function (int $goods, int $shipping, int $tax): void {
                $total = OrderTotalsResolver::shopwiredTotal(new SourceOrderTotalsDTO(
                    1,
                    OrderLifecycleStatus::Processing,
                    self::millionths($goods),
                    self::millionths($shipping),
                    self::millionths($tax),
                ));

                self::assertSame(\intdiv($goods + $shipping + $tax + 5000, 10_000), Pence::of($total));
            },
            WholeNumber::between(0, 10_000_000_000),
            WholeNumber::between(0, 100_000_000),
            WholeNumber::between(0, 2_000_000_000),
        );
    }

    /**
     * @return array{Generator<mixed>, Generator<mixed>} goods lines, then shipping: each an amount in pence and a tax key
     */
    private static function documents(): array
    {
        $line = Generators::tuple(WholeNumber::between(0, 1_000_000), Generators::elements('standard', 'zero', 'eu_goods'));

        return [
            Generators::oneOf(Generators::vector(1, $line), Generators::vector(2, $line), Generators::vector(3, $line)),
            Generators::tuple(WholeNumber::between(1, 100_000), Generators::elements('standard', 'zero', 'eu_shipping')),
        ];
    }

    /**
     * @param non-empty-list<array{int, string}> $lines
     * @param array{int, string} $shipping
     */
    private static function assertTotalIsTheSumOfLines(array $lines, array $shipping): void
    {
        $sum = \array_sum(\array_map(static fn(array $line): int => self::withVat(...$line), [...$lines, $shipping]));

        self::assertSame($sum, self::expectedPence($lines, $shipping));
    }

    /**
     * @param non-empty-list<array{int, string}> $lines
     * @param array{int, string} $shipping
     */
    private static function assertTotalIgnoresLineOrder(array $lines, array $shipping): void
    {
        self::assertSame(self::expectedPence($lines, $shipping), self::expectedPence(\array_reverse($lines), $shipping));
    }

    private static function withVat(int $pence, string $taxKey): int
    {
        return $pence + ($taxKey === 'standard' ? \intdiv($pence * 2 + 5, 10) : 0);
    }

    /**
     * @param non-empty-list<array{int, string}> $lines
     * @param array{int, string} $shipping
     */
    private static function expectedPence(array $lines, array $shipping): int
    {
        $document = new DocumentCoreDTO(
            docNumber: '1001',
            txnDate: new DateTimeImmutable('2026-11-20'),
            billEmail: '',
            customer: new CustomerDraftDTO('Jo Bloggs', 'Jo', 'Bloggs', '', '', '', StructuredAddressDTO::fromContact(SyncOrderFixture::contact())),
            goodsLines: \array_map(static fn(array $line): GoodsLineDraftDTO => new GoodsLineDraftDTO(
                Sku::fromTrusted('SKU-A'),
                '',
                Pence::toMoney($line[0]),
                1,
                Pence::toMoney($line[0]),
                TaxKey::from($line[1]),
            ), $lines),
            shippingLine: new ShippingLineDraftDTO(Pence::toMoney($shipping[0]), TaxKey::from($shipping[1])),
        );

        return Pence::of(OrderTotalsResolver::expectedTotal($document));
    }

    private static function millionths(int $amount): string
    {
        return \bcdiv((string) $amount, '1000000', 6);
    }
}
