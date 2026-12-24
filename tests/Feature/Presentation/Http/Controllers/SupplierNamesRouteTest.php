<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class SupplierNamesRouteTest extends TestCase
{
    use DatabaseTransactions;
    use SendsRoleTokens;

    private const string URL = '/api/suppliers/names';

    private const string VARIATIONS_URL = '/api/products/variations';

    private const string TIMESTAMP = '2026-11-01 10:00:00+00';

    private int $nextExternalId = 2_146_000_000;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
    }

    #[Test]
    public function lists_each_default_supplier_name_once_in_order(): void
    {
        $productId = $this->product('SNR-P');
        $this->variation($productId, 'SNR-1');
        $this->stockItem('SNR-1', default: 'SNR Zebra', others: ['SNR Not Default']);
        $this->variation($productId, 'SNR-2');
        $this->stockItem('SNR-2', default: 'SNR apple');
        $this->variation($productId, 'SNR-3');
        $this->stockItem('SNR-3', default: 'SNR Zebra');
        $this->variation($productId, 'SNR-4');
        $this->stockItem('SNR-4', default: 'SNR Mango');
        $this->variation($productId, 'SNR-NO-STOCK-ITEM');

        self::assertSame(['SNR apple', 'SNR Mango', 'SNR Zebra'], $this->listedFixtureNames());
    }

    #[Test]
    public function includes_a_supplier_used_only_by_variations(): void
    {
        $productId = $this->product('SNR-P');
        $this->stockItem('SNR-P', default: 'SNR Parent Supplier');
        $this->variation($productId, 'SNR-1');
        $this->stockItem('SNR-1', default: 'SNR Variation Supplier');

        self::assertSame(['SNR Variation Supplier'], $this->listedFixtureNames());
    }

    #[Test]
    public function leaves_out_suppliers_no_variation_uses(): void
    {
        DB::table('linnworks.suppliers')->insert([
            'id' => (string) Str::uuid(),
            'pk_supplier_id' => (string) Str::uuid(),
            'supplier_name' => 'SNR Unused',
            'created_at' => self::TIMESTAMP,
            'updated_at' => self::TIMESTAMP,
        ]);
        $this->stockItem('SNR-NOT-IN-SHOP', default: 'SNR Not In Shop');
        $this->variation($this->product('SNR-P'), 'SNR-1');
        $this->stockItem('SNR-1', default: 'SNR Used');

        self::assertSame(['SNR Used'], $this->listedFixtureNames());
    }

    #[Test]
    public function every_name_returned_matches_the_variation_filter(): void
    {
        $productId = $this->product('SNR-P');
        $skuBySupplier = [
            'SNR ACME' => 'SNR-1',
            'SNR Acme' => 'SNR-2',
            "SNR O'Neil & Sons 50%+" => 'SNR-3',
            'SNR Padded ' => 'SNR-4',
        ];
        foreach ($skuBySupplier as $supplier => $sku) {
            $this->variation($productId, $sku);
            $this->stockItem($sku, default: $supplier);
        }

        $matchedSkus = [];
        foreach ($this->listedFixtureNames() as $name) {
            $rows = $this->asRole('standard')
                ->getJson(self::VARIATIONS_URL . '?' . \http_build_query(['default_supplier' => $name]))
                ->assertOk()
                ->json('data');
            $matchedSkus[$name] = \array_column($rows, 'sku');
        }
        \ksort($matchedSkus);

        self::assertSame(\array_map(static fn(string $sku): array => [$sku], $skuBySupplier), $matchedSkus);
    }

    #[Test]
    public function supplier_names_need_a_staff_sign_in(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->asRole('guest')->getJson(self::URL)->assertForbidden();
    }

    /**
     * @return list<string> the returned names this test seeded, since a local database also holds seed data
     */
    private function listedFixtureNames(): array
    {
        $names = $this->asRole('standard')->getJson(self::URL)->assertOk()->json('data');

        return \array_values(\array_filter($names, static fn(string $name): bool => \str_starts_with($name, 'SNR ')));
    }

    private function product(string $sku): string
    {
        $id = (string) Str::uuid();
        $externalId = $this->nextExternalId++;

        DB::table('shopwired.products')->insert([
            'id' => $id,
            'external_id' => $externalId,
            'sku' => $sku,
            'title' => "Supplier names {$sku}",
            'slug' => "snr-{$externalId}",
            'url' => "/snr-{$externalId}",
            'price' => '10.00',
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => '{}',
            'filters' => '{}',
            'shopwired_created_at' => self::TIMESTAMP,
            'shopwired_updated_at' => self::TIMESTAMP,
            'created_at' => self::TIMESTAMP,
            'updated_at' => self::TIMESTAMP,
        ]);

        return $id;
    }

    private function variation(string $productId, string $sku): void
    {
        DB::table('shopwired.product_variations')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $productId,
            'product_external_id' => DB::table('shopwired.products')->where('id', $productId)->value('external_id'),
            'external_id' => $this->nextExternalId++,
            'sku' => $sku,
            'price' => '10.00',
            'stock' => 0,
            'options' => '[]',
            'created_at' => self::TIMESTAMP,
            'updated_at' => self::TIMESTAMP,
        ]);
    }

    /**
     * @param list<string> $others suppliers linked to the item but not its default
     */
    private function stockItem(string $sku, string $default, array $others = []): void
    {
        $stockItemId = (string) Str::uuid();

        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $stockItemId,
            'item_number' => $sku,
            'item_title' => "Stock {$sku}",
            'created_at' => self::TIMESTAMP,
            'updated_at' => self::TIMESTAMP,
        ]);

        foreach ([$default, ...$others] as $name) {
            DB::table('linnworks.stock_item_suppliers')->insert([
                'id' => (string) Str::uuid(),
                'stock_item_id' => $stockItemId,
                'supplier_id' => (string) Str::uuid(),
                'supplier_name' => $name,
                'purchase_price' => '1.0000',
                'is_default' => $name === $default,
                'supplier_currency' => 'GBP',
                'created_at' => self::TIMESTAMP,
                'updated_at' => self::TIMESTAMP,
            ]);
        }
    }
}
