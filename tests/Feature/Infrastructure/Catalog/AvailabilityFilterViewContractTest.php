<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Application\Contracts\Catalog\AvailabilityFilterQueryRepositoryInterface;
use App\Infrastructure\Catalog\Repositories\AvailabilityFilterQueryRepository;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(AvailabilityFilterQueryRepository::class)]
final class AvailabilityFilterViewContractTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT = 2147480121;

    private const int VARIATION = 2147480122;

    private const int SLOT = 11;

    private const array AVAILABLE = ['Available'];

    private const array DISCONTINUED = ['discontinued' => 'Discontinued by manufacturer'];

    #[Test]
    public function lists_an_in_stock_product_for_available(): void
    {
        self::insertProduct(stock: 5, slotValues: []);

        self::assertSame(self::AVAILABLE, self::listedChange());
    }

    #[Test]
    public function lists_a_product_with_only_variation_stock_for_available(): void
    {
        self::insertProduct(stock: 0, slotValues: [], customFields: self::DISCONTINUED);
        self::insertInStockVariation();

        self::assertSame(self::AVAILABLE, self::listedChange());
    }

    #[Test]
    public function lists_a_temporarily_out_of_stock_product_for_available(): void
    {
        self::insertProduct(stock: 0, slotValues: [], customFields: ['discontinued' => '', 'preorder_date' => null]);

        self::assertSame(self::AVAILABLE, self::listedChange());
    }

    #[Test]
    public function clears_an_out_of_stock_preorder(): void
    {
        self::insertProduct(stock: 0, slotValues: self::AVAILABLE, customFields: self::preorderDue(days: 1));

        self::assertSame([], self::listedChange());
    }

    #[Test]
    public function lists_an_out_of_stock_product_for_available_once_its_preorder_date_arrives(): void
    {
        self::insertProduct(stock: 0, slotValues: [], customFields: self::preorderDue(days: 0));

        self::assertSame(self::AVAILABLE, self::listedChange());
    }

    #[Test]
    public function clears_an_out_of_stock_discontinued_product(): void
    {
        self::insertProduct(stock: 0, slotValues: self::AVAILABLE, customFields: self::DISCONTINUED);

        self::assertSame([], self::listedChange());
    }

    #[Test]
    public function keeps_discontinued_stock_available(): void
    {
        self::insertProduct(stock: 5, slotValues: [], customFields: self::DISCONTINUED);

        self::assertSame(self::AVAILABLE, self::listedChange());
    }

    /**
     * @return iterable<string, array{int, list<string>, array<string, string>}>
     */
    public static function productsWithoutDrift(): iterable
    {
        yield 'available and tagged' => [5, self::AVAILABLE, []];
        yield 'unavailable and untagged' => [0, [], self::DISCONTINUED];
    }

    /**
     * @param list<string> $slotValues
     * @param array<string, string> $customFields
     */
    #[Test]
    #[DataProvider('productsWithoutDrift')]
    public function skips_a_product_without_drift(int $stock, array $slotValues, array $customFields): void
    {
        self::insertProduct($stock, $slotValues, $customFields);

        self::assertNull(self::listedChange());
    }

    /** @return list<string>|null the values listed for slot 11, or null when the product is not listed */
    private static function listedChange(): ?array
    {
        $changes = \app(AvailabilityFilterQueryRepositoryInterface::class)->getProductsWithChangedAvailabilityFilters();
        $change = \array_find($changes, static fn(object $change): bool => $change->productId->value === self::PRODUCT);

        if ($change === null) {
            return null;
        }

        self::assertSame(self::SLOT, $change->optionNo);

        return $change->desiredFilterValues;
    }

    /** @return array{preorder_date: int} */
    private static function preorderDue(int $days): array
    {
        return ['preorder_date' => CarbonImmutable::today('Europe/London')->addDays($days)->getTimestamp()];
    }

    /**
     * @param list<string> $slotValues
     * @param array<string, int|string|null> $customFields
     */
    private static function insertProduct(int $stock, array $slotValues, array $customFields = []): void
    {
        $now = \now();
        DB::table('shopwired.products')->insert([
            'external_id' => self::PRODUCT,
            'sku' => 'AVAILABILITY-CONTRACT',
            'title' => 'Availability contract product',
            'slug' => 'availability-contract',
            'url' => '/availability-contract',
            'price' => '10.00',
            'stock' => $stock,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode([]),
            'custom_fields' => \json_encode((object) $customFields),
            'filters' => \json_encode((object) ($slotValues === [] ? [] : [(string) self::SLOT => $slotValues])),
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private static function insertInStockVariation(): void
    {
        $now = \now();
        DB::table('shopwired.product_variations')->insert([
            'product_id' => DB::table('shopwired.products')->where('external_id', self::PRODUCT)->value('id'),
            'external_id' => self::VARIATION,
            'product_external_id' => self::PRODUCT,
            'sku' => 'AVAILABILITY-CONTRACT-V',
            'stock' => 2,
            'options' => \json_encode([]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
