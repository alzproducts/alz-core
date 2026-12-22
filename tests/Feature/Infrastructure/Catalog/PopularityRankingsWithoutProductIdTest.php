<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversNothing]
final class PopularityRankingsWithoutProductIdTest extends TestCase
{
    use DatabaseTransactions;

    private const int ORDER_ID = 2_147_295_001;

    private const int PRODUCT_ID = 2_147_295_002;

    private const int CUSTOMER_ID = 2_147_295_003;

    private const string SKU = 'NO-PRODUCT-ID-RANKING';

    private const int PRODUCT_LINE_QUANTITY = 2;

    #[Test]
    #[TestWith(['catalog.product_popularity_ranking'])]
    #[TestWith(['catalog.credit_product_popularity_ranking'])]
    #[TestWith(['catalog.sku_popularity_ranking'])]
    public function popularity_rankings_leave_out_lines_with_no_product_id(string $ranking): void
    {
        $this->insertProduct();
        $this->insertCreditCustomer();
        $this->saveOrder([
            ShopwiredOrderPayload::product(self::PRODUCT_ID, ['sku' => self::SKU, 'quantity' => self::PRODUCT_LINE_QUANTITY]),
            ShopwiredOrderPayload::product(0, ['title' => 'Same SKU', 'sku' => self::SKU, 'quantity' => 5]),
            ShopwiredOrderPayload::product(0, ['title' => 'Gift voucher', 'sku' => '', 'quantity' => 7]),
        ]);

        self::assertSame(self::PRODUCT_LINE_QUANTITY, (int) DB::table($ranking)->where('parent_external_id', self::PRODUCT_ID)->sole()->recent_qty);
        self::assertFalse(DB::table($ranking)->whereNull('parent_external_id')->exists());
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    private function saveOrder(array $lines): void
    {
        $payload = ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', \now()->subDay()->toIso8601String(), $lines);
        $payload['customer']['id'] = self::CUSTOMER_ID;
        $order = new ShopwiredOrderWebhookParser()->parseOrder(['object' => $payload]);
        self::assertNotNull($order);

        $this->app->make(OrderRepositoryInterface::class)->saveFromWebhook($order);
    }

    private function insertCreditCustomer(): void
    {
        DB::table('shopwired.customers')->insert([
            'id' => (string) Str::uuid(),
            'external_id' => self::CUSTOMER_ID,
            'email' => 'credit@example.test',
            'first_name' => 'Test',
            'last_name' => 'Customer',
            'is_credit_enabled' => true,
            'shopwired_created_at' => \now(),
            'created_at' => \now(),
            'updated_at' => \now(),
        ]);
    }

    private function insertProduct(): void
    {
        DB::table('shopwired.products')->insert([
            'id' => (string) Str::uuid(),
            'external_id' => self::PRODUCT_ID,
            'sku' => self::SKU,
            'title' => 'Ranked product',
            'description' => '',
            'slug' => 'ranked-product',
            'url' => '/ranked-product',
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => '{}',
            'filters' => '{}',
            'shopwired_created_at' => \now(),
            'shopwired_updated_at' => \now(),
            'created_at' => \now(),
            'updated_at' => \now(),
        ]);
    }
}
