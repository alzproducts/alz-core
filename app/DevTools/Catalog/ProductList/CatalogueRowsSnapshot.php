<?php

declare(strict_types=1);

namespace App\DevTools\Catalog\ProductList;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Infrastructure\Database\DatabaseGateway;
use RuntimeException;

final class CatalogueRowsSnapshot
{
    private const array TABLES_PARENTS_BEFORE_CHILDREN = [
        'linnworks.stock_items',
        'linnworks.stock_item_extended_properties',
        'linnworks.stock_item_suppliers',
        'shopwired.categories',
        'shopwired.products',
        'shopwired.product_variations',
    ];

    /** @var array<string, string> */
    private array $rows = [];

    public function __construct(
        private readonly DatabaseGateway $database,
    ) {}

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function capture(): void
    {
        $this->rows = [];

        foreach (self::TABLES_PARENTS_BEFORE_CHILDREN as $table) {
            $value = $this->database->query(
                fn(): mixed => $this->database->connection()->scalar("SELECT COALESCE(jsonb_agg(t), '[]'::jsonb)::text FROM {$table} AS t"),
            );
            $this->rows[$table] = \is_string($value) ? $value : throw new RuntimeException('Could not read the catalogue rows snapshot.');
        }
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function restore(): void
    {
        if ($this->rows === []) {
            return;
        }

        // intentional: TRUNCATE, not DELETE, so the re-inserts append in captured order instead of refilling freed pages;
        // ANALYZE because TRUNCATE resets the planner statistics, and a different plan scans the heaps in another order.
        $this->database->transact(function (): void {
            $connection = $this->database->connection();
            $tables = \implode(', ', \array_keys($this->rows));
            $connection->statement("TRUNCATE {$tables}");

            foreach ($this->rows as $table => $json) {
                $connection->insert("INSERT INTO {$table} SELECT * FROM jsonb_populate_recordset(NULL::{$table}, ?::jsonb)", [$json]);
            }

            $connection->statement("ANALYZE {$tables}");
        });
    }
}
