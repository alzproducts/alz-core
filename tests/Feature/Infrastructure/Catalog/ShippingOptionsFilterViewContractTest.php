<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Domain\Catalog\Product\Enums\ShippingOptionsFilterValue;
use App\Infrastructure\Shopwired\Enums\FilterGroupOptionNo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ShippingOptionsFilterViewContractTest extends TestCase
{
    use DatabaseTransactions;

    private const int UNFILTERED_PRODUCT = 2147480101;

    private const int FILTERED_PRODUCT = 2147480102;

    #[Test]
    public function the_view_targets_the_shipping_options_slot_with_the_next_day_value(): void
    {
        $nextDay = [ShippingOptionsFilterValue::NextDayDeliveryAvailable->value];
        self::insertInStockProduct(self::UNFILTERED_PRODUCT, []);
        self::insertInStockProduct(self::FILTERED_PRODUCT, [(string) FilterGroupOptionNo::ShippingOptions->value => $nextDay]);

        $desired = DB::table('catalog.products_with_changed_shipping_options_filters')
            ->whereIn('product_id', [self::UNFILTERED_PRODUCT, self::FILTERED_PRODUCT])
            ->pluck('desired_filter_values', 'product_id')
            ->all();

        self::assertSame([self::UNFILTERED_PRODUCT], \array_keys($desired));
        self::assertSame($nextDay, \json_decode((string) $desired[self::UNFILTERED_PRODUCT], true, 4, \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, list<string>> $filters
     */
    private static function insertInStockProduct(int $externalId, array $filters): void
    {
        $now = \now();
        DB::table('shopwired.products')->insert([
            'external_id' => $externalId,
            'sku' => "SHIP-OPT-{$externalId}",
            'title' => 'Shipping options contract product',
            'slug' => "ship-opt-{$externalId}",
            'url' => "/ship-opt-{$externalId}",
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode([]),
            'filters' => \json_encode((object) $filters),
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
