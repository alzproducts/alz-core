<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Linnworks\Queries;

use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Inventory\Enums\WeightUnit;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Infrastructure\Linnworks\Queries\ArchivedStockItemFullRow;
use App\Infrastructure\Linnworks\Queries\ArchivedStockItemsFullQuery;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ArchivedStockItemsFullQuery::class)]
#[CoversClass(ArchivedStockItemFullRow::class)]
final class ArchivedStockItemFullRowTest extends TestCase
{
    #[Test]
    public function the_row_hydrates_from_a_wire_row_without_the_query(): void
    {
        $row = ArchivedStockItemFullRow::from($this->validRow());

        $this->assertSame('100376', $row->ItemNumber);
        $this->assertSame('Signs', $row->CategoryName);
    }

    #[Test]
    public function it_casts_a_fully_populated_archived_row_into_a_domain_vo(): void
    {
        $item = $this->mapRow($this->validRow());

        $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $item->stockItemId);
        $this->assertSame('100376', $item->sku);
        $this->assertSame('Vintage sign — archived', $item->title);
        $this->assertSame('5012345678900', $item->barcode);
        $this->assertSame(12.5, $item->purchasePrice);
        $this->assertSame(29.99, $item->retailPrice);
        $this->assertSame(20.0, $item->taxRate);
        $this->assertSame(1.25, $item->weight->value);
        $this->assertSame(WeightUnit::Kilogram, $item->weight->unit);
        $this->assertSame(10.0, $item->dimensions->height);
        $this->assertSame(15.0, $item->dimensions->width);
        $this->assertSame(5.0, $item->dimensions->depth);
        $this->assertFalse($item->isComposite);
        $this->assertSame('11111111-2222-3333-4444-555555555555', $item->categoryId);
        $this->assertSame('Signs', $item->categoryName);
        $this->assertNotNull($item->createdAt);
        $this->assertSame('2024-01-15', $item->createdAt->format('Y-m-d'));
    }

    #[Test]
    public function it_zero_fills_every_stock_level_for_archived_items(): void
    {
        $item = $this->mapRow($this->validRow());

        $this->assertSame(0, $item->quantity);
        $this->assertSame(0, $item->available);
        $this->assertSame(0, $item->inOrder);
        $this->assertSame(0, $item->due);
        $this->assertSame(0, $item->minimumLevel);
        $this->assertFalse($item->jit);
        $this->assertSame([], $item->extendedProperties);
        $this->assertSame([], $item->suppliers);
    }

    #[Test]
    public function it_collapses_negative_tax_rate_to_null_matching_linnworks_sentinel(): void
    {
        $item = $this->mapRow([...$this->validRow(), 'TaxRate' => '-1']);

        $this->assertNull($item->taxRate);
    }

    #[Test]
    public function it_keeps_zero_tax_rate_as_zero_not_null(): void
    {
        $item = $this->mapRow([...$this->validRow(), 'TaxRate' => '0']);

        $this->assertSame(0.0, $item->taxRate);
    }

    #[Test]
    public function it_flips_composite_flag_when_contains_composites_is_true(): void
    {
        $item = $this->mapRow([...$this->validRow(), 'bContainsComposites' => 'True']);

        $this->assertTrue($item->isComposite);
    }

    #[Test]
    public function it_falls_back_to_default_category_name_when_left_join_returned_null(): void
    {
        $item = $this->mapRow([...$this->validRow(), 'CategoryName' => null]);

        $this->assertSame('Default', $item->categoryName);
    }

    #[Test]
    public function it_treats_missing_barcode_as_empty_string(): void
    {
        $item = $this->mapRow([...$this->validRow(), 'BarcodeNumber' => null]);

        $this->assertSame('', $item->barcode);
    }

    #[Test]
    public function it_returns_null_created_at_for_linnworks_sentinel_date(): void
    {
        $item = $this->mapRow([
            ...$this->validRow(),
            'CreationDate' => '0001-01-01T00:00:00',
        ]);

        $this->assertNull($item->createdAt);
    }

    #[Test]
    public function it_clamps_negative_weight_and_dimensions_to_zero(): void
    {
        $item = $this->mapRow([
            ...$this->validRow(),
            'Weight' => '-2.5',
            'DimHeight' => '-1',
            'DimWidth' => '-0.5',
            'DimDepth' => '-10',
        ]);

        $this->assertSame(0.0, $item->weight->value);
        $this->assertSame(0.0, $item->dimensions->height);
        $this->assertSame(0.0, $item->dimensions->width);
        $this->assertSame(0.0, $item->dimensions->depth);
    }

    #[Test]
    public function query_builds_sql_with_read_uncommitted_isolation_level(): void
    {
        $sql = (new ArchivedStockItemsFullQuery())->buildSql();

        $this->assertStringStartsWith('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED;', $sql);
    }

    #[Test]
    public function query_filters_by_archive_flag_and_excludes_empty_skus(): void
    {
        $sql = (new ArchivedStockItemsFullQuery())->buildSql();

        $this->assertStringContainsString('FROM [StockItem] s', $sql);
        $this->assertStringContainsString('LEFT JOIN [ProductCategories] c ON c.CategoryId = s.CategoryId', $sql);
        $this->assertStringContainsString('s.IsArchived = 1', $sql);
        $this->assertStringNotContainsString('bLogicalDelete = 1', $sql);
        $this->assertStringContainsString('s.ItemNumber IS NOT NULL', $sql);
        $this->assertStringContainsString("s.ItemNumber <> ''", $sql);
        $this->assertStringContainsString('ORDER BY s.pkStockItemID', $sql);
    }

    #[Test]
    public function query_excludes_item_numbers_that_appear_on_any_other_stockitem_row(): void
    {
        $sql = (new ArchivedStockItemsFullQuery())->buildSql();

        $this->assertStringContainsString('NOT EXISTS', $sql);
        $this->assertStringContainsString('FROM [StockItem] s2', $sql);
        $this->assertStringContainsString('s2.ItemNumber = s.ItemNumber', $sql);
        $this->assertStringContainsString('s2.pkStockItemID <> s.pkStockItemID', $sql);
    }

    #[Test]
    public function map_response_returns_one_stock_item_per_row(): void
    {
        $query = new ArchivedStockItemsFullQuery();

        $response = new SqlQueryResponse(
            isError: false,
            totalResults: 2,
            columns: [],
            results: [
                $this->validRow(),
                [
                    ...$this->validRow(),
                    'pkStockItemID' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8',
                    'ItemNumber' => '100377',
                ],
            ],
        );

        $items = $query->mapResponse($response);

        $this->assertCount(2, $items);
        $this->assertSame('100376', $items[0]->stockItem->sku);
        $this->assertSame('100377', $items[1]->stockItem->sku);
    }

    #[Test]
    public function map_response_carries_each_rows_archive_and_logical_delete_flags(): void
    {
        $items = (new ArchivedStockItemsFullQuery())->mapResponse(new SqlQueryResponse(
            isError: false,
            totalResults: 2,
            columns: [],
            results: [
                $this->validRow(),
                [
                    ...$this->validRow(),
                    'pkStockItemID' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8',
                    'ItemNumber' => '100377',
                    'bLogicalDelete' => 'False',
                ],
            ],
        ));

        $this->assertTrue($items[0]->isArchived);
        $this->assertTrue($items[0]->isLogicallyDeleted);
        $this->assertTrue($items[1]->isArchived);
        $this->assertFalse($items[1]->isLogicallyDeleted);
    }

    #[Test]
    public function query_selects_the_archive_and_logical_delete_flags(): void
    {
        $sql = (new ArchivedStockItemsFullQuery())->buildSql();

        $this->assertStringContainsString('s.IsArchived, s.bLogicalDelete', $sql);
    }

    #[Test]
    public function map_response_returns_empty_list_when_no_rows(): void
    {
        $query = new ArchivedStockItemsFullQuery();

        $response = new SqlQueryResponse(
            isError: false,
            totalResults: 0,
            columns: [],
            results: [],
        );

        $this->assertSame([], $query->mapResponse($response));
    }

    /**
     * @param  array<string, mixed>  $row
     *
     * @throws InvalidApiResponseException
     */
    private function mapRow(array $row): StockItemFull
    {
        $items = (new ArchivedStockItemsFullQuery())->mapResponse(new SqlQueryResponse(
            isError: false,
            totalResults: 1,
            columns: [],
            results: [$row],
        ));

        return $items[0]->stockItem;
    }

    /**
     * @return array<string, mixed>
     */
    private function validRow(): array
    {
        return [
            'pkStockItemID' => '550e8400-e29b-41d4-a716-446655440000',
            'ItemNumber' => '100376',
            'ItemTitle' => 'Vintage sign — archived',
            'BarcodeNumber' => '5012345678900',
            'PurchasePrice' => '12.5',
            'RetailPrice' => '29.99',
            'TaxRate' => '20',
            'Weight' => '1.25',
            'DimHeight' => '10',
            'DimWidth' => '15',
            'DimDepth' => '5',
            'bContainsComposites' => 'False',
            'CategoryId' => '11111111-2222-3333-4444-555555555555',
            'CategoryName' => 'Signs',
            'CreationDate' => '2024-01-15T09:30:00',
            'IsArchived' => 'True',
            'bLogicalDelete' => 'True',
        ];
    }
}
