<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class CatalogWrapperViewsTest extends TestCase
{
    use DatabaseTransactions;

    /** The migrations that turn the views into wrappers, in the order they run. */
    private const array MIGRATIONS = [
        'database/migrations/2026_12_05_200000_create_catalog_shopwired_linnworks_related_orders_between_function.php',
        'database/migrations/2026_12_05_300000_create_catalog_order_lines_and_line_costs_between_functions.php',
    ];

    private const array VIEWS = [
        'shopwired_linnworks_related_orders' => [
            ['shopwired_order_external_id', 'integer', 1],
            ['linnworks_order_id', 'uuid', 2],
            ['link_type', 'text', 3],
            ['depth', 'integer', 4],
            ['parent_linnworks_order_id', 'uuid', 5],
        ],
        'shopwired_linnworks_order_lines' => [
            ['shopwired_order_line_id', 'uuid', 1],
            ['despatch_unit_cost', 'numeric', 2],
            ['stock_item_id', 'text', 3],
        ],
        'order_line_costs' => [
            ['shopwired_order_line_id', 'uuid', 1],
            ['unit_cost', 'numeric', 2],
            ['cost_source', 'text', 3],
        ],
    ];

    /** @return array<string, array{string}> */
    public static function views(): array
    {
        $views = [];
        foreach (\array_keys(self::VIEWS) as $view) {
            $views[$view] = [$view];
        }

        return $views;
    }

    #[Test]
    #[DataProvider('views')]
    public function the_view_selects_its_function_alone_over_unbounded_placements(string $view): void
    {
        $definition = (string) DB::scalar('SELECT pg_get_viewdef(?::regclass)', ['catalog.' . $view]);
        $tz = '(::timestamp with time zone)?';

        $this->assertMatchesRegularExpression(
            "/^\\s*SELECT\\s[\\w\\s,]+\\sFROM\\s+catalog\\.{$view}_between\\('-infinity'{$tz},\\s*'infinity'{$tz}\\)(\\s+\\w+\\([\\w\\s,]*\\))?\\s*;?\\s*$/",
            $definition,
        );
        $this->assertDoesNotMatchRegularExpression('/\b(JOIN|WHERE|GROUP\s+BY|ORDER\s+BY)\b/i', $definition);
    }

    #[Test]
    public function each_views_columns_are_unchanged_across_the_wrapper_migrations(): void
    {
        $after = $this->columns();

        $migrations = \array_map(static fn(string $path): Migration => require \base_path($path), self::MIGRATIONS);
        foreach (\array_reverse($migrations) as $migration) {
            $migration->down();
        }
        $before = $this->columns();
        foreach ($migrations as $migration) {
            $migration->up();
        }

        $this->assertSame($before, $this->columns());
        $this->assertSame($before, $after);
        $this->assertSame(self::VIEWS, $before);
    }

    /** @return array<string, list<array{string, string, int}>> */
    private function columns(): array
    {
        $columns = \array_fill_keys(\array_keys(self::VIEWS), []);
        $rows = DB::select(
            "SELECT table_name, column_name, data_type, ordinal_position FROM information_schema.columns
             WHERE table_schema = 'catalog' AND table_name = ANY (?::text[]) ORDER BY table_name, ordinal_position",
            ['{' . \implode(',', \array_keys(self::VIEWS)) . '}'],
        );
        foreach ($rows as $row) {
            $columns[$row->table_name][] = [$row->column_name, $row->data_type, (int) $row->ordinal_position];
        }

        return $columns;
    }
}
