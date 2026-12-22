<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Application\QuickBooks\OrderSync\Transformers\LineDraftTransformer;
use App\Domain\QuickBooks\OrderSync\Enums\TaxKey;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;
use Tests\Unit\Application\QuickBooks\OrderSync\SyncOrderFixture;

#[CoversNothing]
final class LineDraftProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function a_goods_line_keeps_its_sku_quantity_and_title_without_commas(): void
    {
        $this->property(
            static function (string $title, int $quantity, int $skuNumber): void {
                $line = SyncOrderFixture::line(quantity: $quantity, title: $title, sku: "ALZ-{$skuNumber}");

                $drafts = LineDraftTransformer::goodsLines(SyncOrderFixture::order(), [$line]);

                self::assertCount(1, $drafts);
                self::assertSame("ALZ-{$skuNumber}", $drafts[0]->itemSku->value);
                self::assertSame($quantity, $drafts[0]->quantity);
                self::assertSame(\implode('', \explode(',', $title)), $drafts[0]->description);
            },
            Generators::string(),
            WholeNumber::between(1, 10_000),
            WholeNumber::between(1, 100_000),
        );
    }

    #[Test]
    public function the_tax_key_depends_only_on_the_rate_and_an_exact_ireland(): void
    {
        $this->property(
            static function (int $percent, string $country): void {
                $order = SyncOrderFixture::order(
                    shippingTotalNet: '4.99',
                    shippingVatRate: (float) $percent,
                    delivery: SyncOrderFixture::contact(country: $country),
                );

                $goods = LineDraftTransformer::goodsLines($order, [SyncOrderFixture::line(vatRate: (float) $percent)])[0]->taxKey;
                $shipping = LineDraftTransformer::shippingLine($order)?->taxKey;

                self::assertSame(
                    match (true) {
                        $percent === 20 => [TaxKey::Standard, TaxKey::Standard],
                        $country === 'Ireland' => [TaxKey::EuGoods, TaxKey::EuShipping],
                        default => [TaxKey::Zero, TaxKey::Zero],
                    },
                    [$goods, $shipping],
                );
            },
            Generators::elements(0, 20),
            Generators::oneOf(Generators::elements('Ireland', 'ireland', 'Ireland ', 'Northern Ireland', 'United Kingdom'), Generators::string()),
        );
    }

    #[Test]
    public function a_shipping_line_exists_exactly_when_shipping_was_charged(): void
    {
        $this->property(
            static function (int $pence): void {
                $order = SyncOrderFixture::order(shippingTotalNet: Pence::toMoney($pence)->toString());

                $shipping = LineDraftTransformer::shippingLine($order);

                self::assertSame($pence === 0 ? null : $pence, $shipping === null ? null : Pence::of($shipping->amount));
            },
            Generators::oneOf(Generators::elements(0, 1), WholeNumber::between(0, 100_000)),
        );
    }
}
