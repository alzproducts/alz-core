<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\LookupTables;

use App\Application\Contracts\LookupTableProviderInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;

final readonly class ProductLookupTableProvider implements LookupTableProviderInterface
{
    public function __construct(
        private DatabaseGateway $database,
    ) {}

    public function getTableKey(): string
    {
        return 'product_enrichment';
    }

    public function getSourceName(): string
    {
        return 'Linnworks/ShopWired';
    }

    /**
     * @return list<string>
     */
    public function getHeaders(): array
    {
        return ['sku', 'group_identifier', 'title', 'default_category', 'default_supplier'];
    }

    /**
     * @return list<list<string>>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function fetchRows(): array
    {
        /** @var list<object{sku: string, group_identifier: string, title: string, default_category: string|null, default_supplier: string|null}> $results */
        $results = $this->database->query(
            fn(): array => $this->database->connection()->select($this->buildQuery()),
        );

        return \array_map(
            static fn(object $row): array => [
                $row->sku,
                $row->group_identifier,
                $row->title,
                $row->default_category ?? '',
                $row->default_supplier ?? '',
            ],
            $results,
        );
    }

    private function buildQuery(): string
    {
        return <<<'SQL'
            SELECT DISTINCT ON (sku)
                sku,
                COALESCE(group_identifier, sku) AS group_identifier,
                title,
                default_category,
                default_supplier
            FROM (
                SELECT
                    p.sku AS sku,
                    p.external_id::text AS group_identifier,
                    p.title AS title,
                    si.category_name AS default_category,
                    s.supplier_name AS default_supplier
                FROM shopwired.products p
                LEFT JOIN linnworks.stock_items si ON si.item_number = p.sku
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id AND s.is_default = true
                WHERE p.sku IS NOT NULL AND p.sku != ''

                UNION ALL

                SELECT
                    pv.sku AS sku,
                    pv.product_external_id::text AS group_identifier,
                    p.title AS title,
                    si.category_name AS default_category,
                    s.supplier_name AS default_supplier
                FROM shopwired.product_variations pv
                JOIN shopwired.products p ON p.external_id = pv.product_external_id
                LEFT JOIN linnworks.stock_items si ON si.item_number = pv.sku
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id AND s.is_default = true
                WHERE pv.sku IS NOT NULL AND pv.sku != ''

                UNION ALL

                SELECT
                    si.item_number AS sku,
                    si.item_number AS group_identifier,
                    si.item_title AS title,
                    si.category_name AS default_category,
                    s.supplier_name AS default_supplier
                FROM linnworks.stock_items si
                LEFT JOIN linnworks.stock_item_suppliers s
                    ON s.stock_item_id = si.stock_item_id AND s.is_default = true
                WHERE si.item_number != ''
                AND NOT EXISTS (
                    SELECT 1 FROM shopwired.products p WHERE p.sku = si.item_number
                )
                AND NOT EXISTS (
                    SELECT 1 FROM shopwired.product_variations pv WHERE pv.sku = si.item_number
                )
            ) combined
            ORDER BY sku, default_supplier NULLS LAST
            SQL;
    }
}
