<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Infrastructure\Database\DatabaseGateway;

final readonly class EloquentProductStockRepository implements ProductStockRepositoryInterface
{
    public function __construct(
        private DatabaseGateway $dbGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return list<ItemStockLevel>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getAllStockLevelsFlooredAtZero(): array
    {
        return $this->dbGateway->query(function (): array {
            $sql = <<<'SQL'
                SELECT sku, GREATEST(COALESCE(stock, 0), 0) AS stock
                FROM shopwired.products
                WHERE sku IS NOT NULL
                UNION
                SELECT sku, GREATEST(COALESCE(stock, 0), 0) AS stock
                FROM shopwired.product_variations
                WHERE sku IS NOT NULL
                SQL;

            /** @var list<object{sku: string, stock: int}> $rows */
            $rows = $this->dbGateway->connection()->select($sql);

            return self::mapToItemStockLevels($rows);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @param list<Sku> $skus
     *
     * @return list<ItemStockLevel>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getStockLevelsFlooredAtZeroBySkus(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        $skuValues = \array_map(static fn(Sku $sku): string => $sku->value, $skus);
        $placeholders = \implode(',', \array_fill(0, \count($skuValues), '?'));

        return $this->dbGateway->query(function () use ($skuValues, $placeholders): array {
            $sql = <<<SQL
                SELECT sku, GREATEST(COALESCE(stock, 0), 0) AS stock
                FROM shopwired.products
                WHERE sku IN ({$placeholders})
                UNION
                SELECT sku, GREATEST(COALESCE(stock, 0), 0) AS stock
                FROM shopwired.product_variations
                WHERE sku IN ({$placeholders})
                SQL;

            /** @var list<object{sku: string, stock: int}> $rows */
            $rows = $this->dbGateway->connection()->select(
                $sql,
                \array_merge($skuValues, $skuValues),
            );

            return self::mapToItemStockLevels($rows);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @return list<Sku>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getUnconfirmedPushSkus(): array
    {
        return $this->dbGateway->query(function (): array {
            /** @var list<object{sku: string}> $rows */
            $rows = $this->dbGateway->connection()->select('SELECT sku FROM shopwired.unconfirmed_stock_pushes');

            return \array_map(static fn(object $row): Sku => Sku::fromTrusted($row->sku), $rows);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function markPushUnconfirmed(array $items): void
    {
        if ($items === []) {
            return;
        }

        // intentional: unique, as ON CONFLICT DO UPDATE refuses to touch the same row twice in one statement.
        $skus = \array_values(\array_unique(self::skuValues($items)));

        $this->dbGateway->runSql(
            'INSERT INTO shopwired.unconfirmed_stock_pushes AS pushes (sku) VALUES ' . \implode(', ', \array_fill(0, \count($skus), '(?)'))
                . ' ON CONFLICT (sku) DO UPDATE SET attempts = pushes.attempts + 1',
            $skus,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @param list<ItemStockLevel> $items
     *
     * @return list<Sku>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function recordRefusedPush(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $skus = self::skuValues($items);
        $placeholders = \implode(',', \array_fill(0, \count($skus), '?'));

        return $this->dbGateway->transact(function () use ($skus, $placeholders): array {
            $this->dbGateway->runSql(
                "UPDATE shopwired.unconfirmed_stock_pushes SET refusals = refusals + 1 WHERE sku IN ({$placeholders})",
                $skus,
            );

            /** @var list<object{sku: string}> $rows */
            $rows = $this->dbGateway->connection()->select(
                "DELETE FROM shopwired.unconfirmed_stock_pushes WHERE sku IN ({$placeholders}) AND refusals >= ? AND refusals = attempts RETURNING sku",
                [...$skus, self::MAX_REFUSED_PUSHES],
            );

            return \array_map(static fn(object $row): Sku => Sku::fromTrusted($row->sku), $rows);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function recordConfirmedPush(array $items): void
    {
        if ($items === []) {
            return;
        }

        $this->dbGateway->transact(function () use ($items): void {
            $this->updateStockLevels($items);
            $this->clearUnconfirmed($items);
        });
    }

    /**
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function updateStockLevels(array $items): void
    {
        if ($items === []) {
            return;
        }

        $skuValues = \array_map(static fn(ItemStockLevel $item): string => $item->sku->value, $items);
        $typeMap = $this->buildTypeMap($skuValues);

        $productItems = \array_values(\array_filter(
            $items,
            static fn(ItemStockLevel $i): bool => ($typeMap[$i->sku->value] ?? null) === 'product',
        ));

        $variationItems = \array_values(\array_filter(
            $items,
            static fn(ItemStockLevel $i): bool => ($typeMap[$i->sku->value] ?? null) === 'variation',
        ));

        if ($productItems === [] && $variationItems === []) {
            return;
        }

        $this->dbGateway->transact(function () use ($productItems, $variationItems): void {
            if ($productItems !== []) {
                $this->bulkUpdateStock('shopwired.products', $productItems);
            }

            if ($variationItems !== []) {
                $this->bulkUpdateStock('shopwired.product_variations', $variationItems);
            }
        });
    }

    /**
     * @param list<ItemStockLevel> $items
     *
     * @return list<string>
     */
    private static function skuValues(array $items): array
    {
        return \array_map(static fn(ItemStockLevel $item): string => $item->sku->value, $items);
    }

    /**
     * @param list<object{sku: string, stock: int}> $rows
     *
     * @return list<ItemStockLevel>
     */
    private static function mapToItemStockLevels(array $rows): array
    {
        return \array_map(
            static fn(object $row): ItemStockLevel => new ItemStockLevel(
                sku: Sku::fromTrusted($row->sku),
                quantity: $row->stock,
            ),
            $rows,
        );
    }

    /**
     * @param list<string> $skuValues
     *
     * @return array<string, 'product'|'variation'>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function buildTypeMap(array $skuValues): array
    {
        $placeholders = \implode(',', \array_fill(0, \count($skuValues), '?'));

        return $this->dbGateway->query(function () use ($skuValues, $placeholders): array {
            $sql = <<<SQL
                SELECT sku, 'product' AS type
                FROM shopwired.products
                WHERE sku IN ({$placeholders})
                UNION
                SELECT sku, 'variation' AS type
                FROM shopwired.product_variations
                WHERE sku IN ({$placeholders})
                SQL;

            /** @var list<object{sku: string, type: string}> $rows */
            $rows = $this->dbGateway->connection()->select(
                $sql,
                \array_merge($skuValues, $skuValues),
            );

            /** @var array<string, 'product'|'variation'> $map */
            $map = [];

            foreach ($rows as $row) {
                /** @var 'product'|'variation' $type */
                $type = $row->type;
                $map[$row->sku] = $type;
            }

            return $map;
        });
    }

    /**
     * @param list<ItemStockLevel> $items
     */
    private function clearUnconfirmed(array $items): void
    {
        $placeholders = \implode(',', \array_fill(0, \count($items), '?'));

        $this->dbGateway->connection()->statement(
            "DELETE FROM shopwired.unconfirmed_stock_pushes WHERE sku IN ({$placeholders})",
            self::skuValues($items),
        );
    }

    /**
     * @param list<ItemStockLevel> $items
     */
    private function bulkUpdateStock(string $table, array $items): void
    {
        $valuesPairs = \implode(
            ', ',
            \array_fill(0, \count($items), '(?::text, ?::int)'),
        );

        $bindings = [];

        foreach ($items as $item) {
            $bindings[] = $item->sku->value;
            $bindings[] = $item->quantity;
        }

        $this->dbGateway->connection()->statement(
            "UPDATE {$table} AS t SET stock = c.stock FROM (VALUES {$valuesPairs}) AS c(sku, stock) WHERE t.sku = c.sku",
            $bindings,
        );
    }
}
