<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class CostPriceChangeSkuWidthTest extends TestCase
{
    #[Test]
    public function the_change_log_sku_column_holds_any_linnworks_item_number(): void
    {
        self::assertSame(
            self::maxLength('linnworks', 'stock_items', 'item_number'),
            self::maxLength('catalog', 'cost_price_changes', 'sku'),
        );
    }

    private static function maxLength(string $schema, string $table, string $column): int
    {
        $length = DB::table('information_schema.columns')
            ->where('table_schema', $schema)
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->value('character_maximum_length');
        self::assertIsInt($length, "{$schema}.{$table}.{$column} has no character length");

        return $length;
    }
}
