<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Queries\ProductList;

use App\Application\Catalog\Queries\ProductListQueryParams;
use App\Application\Contracts\Catalog\ProductListReaderInterface;
use App\Domain\Catalog\Product\Enums\ProductFilterField;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Infrastructure\Catalog\Queries\ProductList\ProductListSql;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProductListSql::class)]
final class ProductListSourceTablesGuardTest extends TestCase
{
    private const string FRAGMENT_TABLE = 'catalog.product_list_fragments';

    /** @var list<string> */
    private const array PINNED_SOURCE_TABLES = [
        'catalog.cost_price_changes',
        'catalog.free_delivery_shipping_costs',
        'catalog.product_extra_data',
        'catalog.product_popularity_ranking_config',
        'catalog.product_popularity_snapshots',
        'catalog.sku_popularity_ranking_config',
        'catalog.sku_popularity_snapshots',
        'linnworks.stock_item_suppliers',
        'linnworks.stock_items',
        'operations.price_periods',
        'shopwired.categories',
        'shopwired.custom_field_definitions',
        'shopwired.product_variations',
        'shopwired.products',
    ];

    #[Test]
    public function the_products_list_reads_exactly_the_pinned_source_tables(): void
    {
        $sources = $this->sourceTables($this->listStatementRelations());

        $added = \array_values(\array_diff($sources, self::PINNED_SOURCE_TABLES));
        $removed = \array_values(\array_diff(self::PINNED_SOURCE_TABLES, $sources));

        self::assertSame(
            [],
            $added,
            'New source table(s) feed the products list: ' . \implode(', ', $added)
            . '. Confirm the list fingerprint covers each (its data must reach ProductListSql list_inputs)'
            . ' before adding it to PINNED_SOURCE_TABLES.',
        );
        self::assertSame(
            [],
            $removed,
            'Pinned source table(s) no longer feed the products list: ' . \implode(', ', $removed)
            . '. Remove them from PINNED_SOURCE_TABLES.',
        );
    }

    /** @return list<string> */
    private function listStatementRelations(): array
    {
        $statements = [];
        DB::listen(static function (QueryExecuted $event) use (&$statements): void {
            $statements[] = $event->sql;
        });

        $this->app->make(ProductListReaderInterface::class)->page(new ProductListQueryParams(
            pagination: PageRequest::from(1, 1),
            filters: [ProductFilterField::Sku->value => 'GUARD-SOURCE-TABLES-NO-MATCH'],
        ));

        self::assertTrue(
            \array_any($statements, static fn(string $sql): bool => \str_starts_with($sql, 'WITH page AS MATERIALIZED')),
            'The list statement did not run',
        );

        return self::relationsNamedIn(\implode("\n", $statements));
    }

    /**
     * Follows each function the SQL calls into its body: Postgres records no dependencies for a string body.
     *
     * @return list<string>
     */
    private static function relationsNamedIn(string $sql): array
    {
        $relations = [];
        $visited = [];
        $pending = [$sql];

        while ($pending !== []) {
            foreach (self::qualifiedNames(\array_pop($pending)) as $name) {
                if (isset($visited[$name])) {
                    continue;
                }
                $visited[$name] = true;

                if (self::relkind($name) !== null) {
                    $relations[] = $name;
                }
                \array_push($pending, ...self::functionBodies($name));
            }
        }

        return $relations;
    }

    /** @return list<string> */
    private static function qualifiedNames(string $sql): array
    {
        \preg_match_all('/"?([a-z_][a-z0-9_]*)"?\."?([a-z_][a-z0-9_]*)"?/i', $sql, $matches, \PREG_SET_ORDER);

        return \array_values(\array_unique(\array_map(static fn(array $match): string => "{$match[1]}.{$match[2]}", $matches)));
    }

    /** @return list<string> */
    private static function functionBodies(string $function): array
    {
        [$schema, $name] = \explode('.', $function, 2);

        return \array_map(static fn(object $row): string => (string) $row->prosrc, DB::select(
            'SELECT p.prosrc FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = ? AND p.proname = ?',
            [$schema, $name],
        ));
    }

    /**
     * @param list<string> $relations
     *
     * @return list<string>
     */
    private function sourceTables(array $relations): array
    {
        $tables = [];
        $visited = [];
        $pending = $relations;

        while ($pending !== []) {
            $relation = \array_pop($pending);
            if (isset($visited[$relation])) {
                continue;
            }
            $visited[$relation] = true;

            $relkind = self::relkind($relation);
            if ($relkind === 'r' || $relkind === 'p') {
                $tables[] = $relation;

                continue;
            }

            self::assertSame('v', $relkind, "Cannot resolve the source tables of {$relation} (relkind {$relkind}): view_table_usage covers plain views only");
            \array_push($pending, ...self::viewUsage($relation));
        }

        $tables = \array_values(\array_diff($tables, [self::FRAGMENT_TABLE]));
        \sort($tables);

        return $tables;
    }

    /**
     * @return list<string>
     */
    private static function viewUsage(string $view): array
    {
        [$schema, $name] = \explode('.', $view, 2);

        return \array_map(
            static fn(object $row): string => $row->table_schema . '.' . $row->table_name,
            DB::select(
                'SELECT DISTINCT table_schema, table_name FROM information_schema.view_table_usage WHERE view_schema = ? AND view_name = ?',
                [$schema, $name],
            ),
        );
    }

    private static function relkind(string $relation): ?string
    {
        $row = DB::selectOne('SELECT c.relkind FROM pg_class c WHERE c.oid = to_regclass(?)', [$relation]);

        return \is_object($row) && \is_string($row->relkind) ? $row->relkind : null;
    }
}
