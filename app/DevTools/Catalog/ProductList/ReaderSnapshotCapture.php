<?php

declare(strict_types=1);

namespace App\DevTools\Catalog\ProductList;

use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Repositories\CreditTierDriftSql;
use App\Infrastructure\Catalog\Repositories\MarginTierDriftSql;
use App\Infrastructure\Catalog\Repositories\RelatedProductsAlgorithmParamsRepository;
use App\Infrastructure\Catalog\Repositories\RelatedProductsQueryRepository;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Shopwired\Repositories\EloquentProductRepository;
use ReflectionException;
use RuntimeException;

final readonly class ReaderSnapshotCapture
{
    private const string OFFERS_SQL = 'SELECT * FROM catalog.products_with_changed_offers_filters ORDER BY product_id, desired_filter_values::text';

    private const int PROBE_PRODUCT_ID = ProductListRequestShapes::DETAIL_PRODUCT_IDS[0];

    private const string LATEST_CREDIT_SNAPSHOT_FORCING_ONE_DRIFT_ROW_SQL = <<<'SQL'
        INSERT INTO catalog.credit_product_popularity_snapshots (
            snapshot_date, algorithm_version, parent_external_id, calculated_sort_order, main_qty, main_turnover,
            recent_qty, recent_turnover, main_qty_rank, main_turnover_rank, recent_qty_rank, recent_turnover_rank,
            main_score, recent_score, final_score, trend, credit_tier
        ) VALUES ('2099-12-31', 1, ?, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 'bench-probe')
        SQL;

    private const string CONFLICTING_ON_SALE_FILTER_FORCING_ONE_DRIFT_ROW_SQL = <<<'SQL'
        UPDATE shopwired.products
        SET filters = jsonb_set(COALESCE(filters, '{}'::jsonb), '{14}', '["on sale", "On Sale"]'::jsonb)
        WHERE external_id = ?
        SQL;

    public function __construct(
        private EloquentProductRepository $products,
        private DatabaseGateway $database,
        private RelatedProductsAlgorithmParamsRepository $relatedParams,
        private RelatedProductsQueryRepository $related,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ReflectionException
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function capture(): array
    {
        return [
            'reader-detail-product-views' => $this->detailViews(),
            'reader-margin-tier-drift' => $this->rows('SELECT * FROM (' . MarginTierDriftSql::SQL . ') AS drift ORDER BY external_id, target_label'),
            'reader-credit-tier-drift' => $this->probedRows(self::LATEST_CREDIT_SNAPSHOT_FORCING_ONE_DRIFT_ROW_SQL, 'SELECT * FROM (' . CreditTierDriftSql::SQL . ') AS drift ORDER BY external_id, target_label NULLS FIRST'),
            'reader-related-products' => $this->relatedProducts(),
            'reader-offers-filters' => $this->probedRows(self::CONFLICTING_ON_SALE_FILTER_FORCING_ONE_DRIFT_ROW_SQL, self::OFFERS_SQL),
        ];
    }

    /**
     * @return array<int, mixed>
     *
     * @throws ReflectionException
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    private function detailViews(): array
    {
        $views = [];

        foreach (ProductListRequestShapes::DETAIL_PRODUCT_IDS as $productId) {
            $view = $this->products->findDetailedProductView(IntId::from($productId), ProductInclude::cases());
            $views[$productId] = SnapshotValueNormalizer::normalize($view);
        }

        return $views;
    }

    /**
     * @return array<int, list<int>>
     *
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    private function relatedProducts(): array
    {
        $map = $this->related->computeRelatedProducts($this->relatedParams->getActiveParams());
        \ksort($map);

        return \array_map(
            static fn(array $relatedIds): array => \array_map(static fn(IntId $id): int => $id->value, $relatedIds),
            $map,
        );
    }

    /**
     * @return list<array<mixed>>
     *
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    private function probedRows(string $probeSql, string $sql): array
    {
        $connection = $this->database->connection();
        $connection->beginTransaction();

        try {
            $this->database->runSql($probeSql, [self::PROBE_PRODUCT_ID]);

            return $this->rows($sql);
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * @return list<array<mixed>>
     *
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    private function rows(string $sql): array
    {
        /** @var list<object> $rows */
        $rows = $this->database->query(fn(): array => $this->database->connection()->select($sql));

        return \array_map(static fn(object $row): array => \get_object_vars($row), $rows);
    }
}
