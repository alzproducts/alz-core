<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Reports;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class VatReplaySqlTest extends TestCase
{
    use DatabaseTransactions;

    private int $nextExternalId = 2_140_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Transactional DDL, rolled back with the test: stores a line without a VAT rate whether or not the nullable migration has landed.
        DB::statement('ALTER TABLE shopwired.order_products ALTER COLUMN vat_rate DROP NOT NULL');
    }

    #[Test]
    public function an_order_with_an_underivable_null_line_vat_rate_is_counted_as_unmapped_and_not_replayed(): void
    {
        $before = $this->replay();

        $this->order([null], price: '0.000000', priceVat: '0.000000');

        $after = $this->replay();
        $this->assertSame(1, $this->unmapped($after) - $this->unmapped($before));
        $this->assertSame(0, $this->replayed($after) - $this->replayed($before));
    }

    #[Test]
    public function an_order_with_a_null_line_vat_rate_derived_as_20_percent_is_replayed_and_not_unmapped(): void
    {
        $before = $this->replay();

        $this->order([null]);

        $after = $this->replay();
        $this->assertSame(0, $this->unmapped($after) - $this->unmapped($before));
        $this->assertSame(1, $this->replayed($after) - $this->replayed($before));
    }

    #[Test]
    public function an_order_whose_lines_are_all_20_percent_is_replayed_and_not_unmapped(): void
    {
        $before = $this->replay();

        $this->order(['20.0', '20.0']);

        $after = $this->replay();
        $this->assertSame(0, $this->unmapped($after) - $this->unmapped($before));
        $this->assertSame(1, $this->replayed($after) - $this->replayed($before));
    }

    /** @param list<?string> $lineRates */
    private function order(array $lineRates, string $price = '10.000000', string $priceVat = '2.000000'): void
    {
        $externalId = $this->nextExternalId++;
        $orderId = (string) Str::uuid();

        DB::table('shopwired.orders')->insert([
            'id' => $orderId,
            'external_id' => $externalId,
            'reference' => $externalId - 2_130_000_000,
            'total' => '12.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'original_shipping_total_net' => '0.000000',
            'tax_value' => '2.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => 'processing',
            'customer_id' => 1,
            'customer_type' => 1,
            'billing_name' => 'Test Buyer',
            'billing_email' => 'buyer@example.test',
            'billing_address_line1' => '1 Test Street',
            'billing_city' => 'Testville',
            'billing_postcode' => 'TE1 1ST',
            'billing_country' => 'United Kingdom',
            'delivery_name' => 'Test Buyer',
            'delivery_email' => 'buyer@example.test',
            'delivery_address_line1' => '1 Test Street',
            'delivery_city' => 'Testville',
            'delivery_postcode' => 'TE1 1ST',
            'delivery_country' => 'United Kingdom',
            'shipping_charge_net' => '0.000000',
            'payment_method' => 'card',
            'order_placed_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        foreach ($lineRates as $index => $rate) {
            DB::table('shopwired.order_products')->insert([
                'id' => (string) Str::uuid(),
                'order_id' => $orderId,
                'order_external_id' => $externalId,
                'external_id' => $index + 1,
                'title' => 'Line',
                'sku' => 'SKU' . $index,
                'price' => $price,
                'price_vat' => $priceVat,
                'total' => $price,
                'total_vat' => $priceVat,
                'original_price' => $price,
                'quantity' => 1,
                'vat_rate' => $rate,
                'created_at' => '2026-11-01 10:00:00+00',
                'updated_at' => '2026-11-01 10:00:00+00',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function replay(): array
    {
        $path = \base_path('database/reports/vat-replay.sql');
        $sql = \str_replace(":'sql_sha256'", "'test'", (string) \file_get_contents($path));
        $row = DB::selectOne($sql);
        $this->assertNotNull($row);

        /** @var array<string, mixed> */
        return \json_decode((string) \array_values((array) $row)[0], true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $report */
    private function unmapped(array $report): int
    {
        return (int) $report['excluded']['unmapped_rate'];
    }

    /** @param array<string, mixed> $report */
    private function replayed(array $report): int
    {
        return (int) $report['m1']['per_line']['orders'];
    }
}
