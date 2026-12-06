<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversNothing]
final class OrderProductWithoutVatRateTest extends TestCase
{
    use DatabaseTransactions;

    private const int ORDER_ID = 2_147_435_001;

    #[Test]
    public function a_line_without_a_vat_rate_key_parses_to_a_null_rate(): void
    {
        $line = ShopwiredOrderPayload::product(1);
        unset($line['vat_rate']);

        $order = $this->parse([$line, ShopwiredOrderPayload::product(2)]);

        self::assertCount(2, $order->products);
        self::assertNull($order->products[0]->vatRate);
        self::assertSame(20.0, $order->products[1]->vatRate);
    }

    #[Test]
    public function a_line_with_a_null_vat_rate_parses_to_a_null_rate(): void
    {
        $order = $this->parse([ShopwiredOrderPayload::product(1, ['vat_rate' => null])]);

        self::assertNull($order->products[0]->vatRate);
    }

    #[Test]
    public function the_repository_stores_null_for_a_missing_rate_and_the_rate_for_a_supplied_one(): void
    {
        $line = ShopwiredOrderPayload::product(1);
        unset($line['vat_rate']);
        $this->save([$line, ShopwiredOrderPayload::product(2)]);

        self::assertNull($this->stored('order_products', 1)->vat_rate);
        self::assertSame(20.0, (float) $this->stored('order_products', 2)->vat_rate);
    }

    #[Test]
    public function the_resolved_view_derives_a_missing_rate_and_flags_it(): void
    {
        $this->save([
            ShopwiredOrderPayload::product(1, ['vat_rate' => null, 'price' => 14.95, 'price_vat' => 2.99]),
            ShopwiredOrderPayload::product(2, ['vat_rate' => 5]),
        ]);

        $derived = $this->stored('order_products_resolved', 1);
        self::assertSame(20.0, (float) $derived->vat_rate);
        self::assertTrue($derived->vat_rate_derived);

        $supplied = $this->stored('order_products_resolved', 2);
        self::assertSame(5.0, (float) $supplied->vat_rate);
        self::assertFalse($supplied->vat_rate_derived);
    }

    #[Test]
    public function the_derived_rate_is_rounded_to_a_whole_percentage(): void
    {
        $this->save([ShopwiredOrderPayload::product(1, ['vat_rate' => null, 'price' => 0.99, 'price_vat' => 0.20])]);

        self::assertSame(20.0, (float) $this->stored('order_products_resolved', 1)->vat_rate);
    }

    #[Test]
    public function a_zero_priced_line_without_a_rate_stays_null(): void
    {
        $this->save([ShopwiredOrderPayload::product(1, ['vat_rate' => null, 'price' => 0, 'price_vat' => 0])]);

        $row = $this->stored('order_products_resolved', 1);
        self::assertNull($row->vat_rate);
        self::assertFalse($row->vat_rate_derived);
    }

    #[Test]
    public function a_line_whose_ratio_cannot_be_a_rate_reads_back_null_instead_of_failing_the_read(): void
    {
        $this->save([ShopwiredOrderPayload::product(1, ['vat_rate' => null, 'price' => 0.01, 'price_vat' => 1.00])]);

        $row = $this->stored('order_products_resolved', 1);
        self::assertNull($row->vat_rate);
        self::assertFalse($row->vat_rate_derived);
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private function parse(array $lines): Order
    {
        $order = new ShopwiredOrderWebhookParser()->parseOrder([
            'object' => ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', products: $lines),
        ]);
        self::assertNotNull($order);

        return $order;
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private function save(array $lines): void
    {
        $this->app->make(OrderRepositoryInterface::class)->saveFromWebhook($this->parse($lines));
    }

    private function stored(string $relation, int $externalId): object
    {
        return DB::table('shopwired.' . $relation)
            ->where('order_external_id', self::ORDER_ID)
            ->where('external_id', $externalId)
            ->sole();
    }
}
