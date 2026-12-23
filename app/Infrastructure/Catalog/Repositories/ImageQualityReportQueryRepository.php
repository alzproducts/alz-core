<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\Enums\ProductImageQualityTier;
use App\Application\Catalog\Queries\ImageQualityReportQueryParams;
use App\Application\Catalog\Results\ImageQualityProgressDTO;
use App\Application\Catalog\Results\ImageQualityReportResult;
use App\Application\Catalog\Results\ImageQualityReportRowDTO;
use App\Application\Catalog\Results\ProductImageMasterResult;
use App\Application\Contracts\Catalog\ImageQualityReportQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\PaginatedList;
use App\Infrastructure\Database\DatabaseGateway;
use Override;

/**
 * One statement counts and pages the products. A page past the last still returns one row, holding the counts and a null product_id.
 *
 * @phpstan-type PageRow object{total: int, images: int, images_with_uploaded_master: int, images_with_small_side: int, product_id: int, title: string, thumbnail_url: string|null, quality_tier: string|null, width: int, height: int, source: string, images_needing_work: int}
 * @phpstan-type EmptyPageRow object{total: int, images: int, images_with_uploaded_master: int, images_with_small_side: int, product_id: null}
 */
final readonly class ImageQualityReportQueryRepository implements ImageQualityReportQueryRepositoryInterface
{
    private const string SQL = <<<'SQL'
        WITH
        product_image AS MATERIALIZED (
            SELECT i.*, p.title, p.popularity_rank
            FROM catalog.products_view p
            JOIN catalog.product_images_view i ON i.product_external_id = p.external_id AND i.is_on_product
            WHERE p.is_active
        ),
        worst_master AS (
            SELECT DISTINCT ON (product_external_id) product_external_id, quality_tier, width, height, source
            FROM product_image
            WHERE quality_tier IS NOT NULL
            ORDER BY product_external_id, array_position(ARRAY['poor', 'acceptable', 'good'], quality_tier::text), least(width, height), id
        ),
        report AS MATERIALIZED (
            SELECT i.product_external_id AS product_id, i.title, w.quality_tier, w.width, w.height, w.source,
                (array_agg(i.shopwired_url ORDER BY i.position NULLS LAST, i.created_at, i.id) FILTER (WHERE i.shopwired_url IS NOT NULL))[1] AS thumbnail_url,
                count(*) FILTER (WHERE i.needs_work) AS images_needing_work,
                row_number() OVER (ORDER BY bool_or(i.has_small_side) DESC, i.popularity_rank NULLS LAST, i.product_external_id) AS place
            FROM product_image i
            LEFT JOIN worst_master w ON w.product_external_id = i.product_external_id
            WHERE :tier::text IS NULL OR w.quality_tier = :tier::text
            GROUP BY i.product_external_id, i.title, i.popularity_rank, w.quality_tier, w.width, w.height, w.source
            HAVING bool_or(i.needs_work)
        )
        SELECT (SELECT count(*) FROM report) AS total, progress.*, page.*
        FROM (SELECT count(*) AS images, count(*) FILTER (WHERE has_uploaded_master) AS images_with_uploaded_master,
            count(*) FILTER (WHERE has_small_side) AS images_with_small_side FROM product_image) progress
        LEFT JOIN (SELECT * FROM report ORDER BY place LIMIT :per_page OFFSET :skipped) page ON true
        ORDER BY page.place
        SQL;

    public function __construct(
        private DatabaseGateway $dbGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function report(ImageQualityReportQueryParams $params): ImageQualityReportResult
    {
        $pagination = $params->pagination;

        /** @var non-empty-list<PageRow>|array{EmptyPageRow} $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select(self::SQL, [
            'tier' => $params->lowestTier?->value,
            'per_page' => $pagination->perPage,
            'skipped' => ($pagination->page - 1) * $pagination->perPage,
        ]));

        return new ImageQualityReportResult(
            rows: PaginatedList::fromPage(
                items: self::items($rows),
                total: $rows[0]->total,
                perPage: $pagination->perPage,
                currentPage: $pagination->page,
            ),
            progress: new ImageQualityProgressDTO(
                images: $rows[0]->images,
                imagesWithUploadedMaster: $rows[0]->images_with_uploaded_master,
                imagesWithSmallSide: $rows[0]->images_with_small_side,
            ),
        );
    }

    /**
     * @param non-empty-list<PageRow>|array{EmptyPageRow} $rows
     *
     * @return list<ImageQualityReportRowDTO>
     */
    private static function items(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (self::isPageRow($row)) {
                $items[] = self::item($row);
            }
        }

        return $items;
    }

    /**
     * @param PageRow|EmptyPageRow $row
     *
     * @phpstan-assert-if-true PageRow $row
     */
    private static function isPageRow(object $row): bool
    {
        return $row->product_id !== null;
    }

    /**
     * @param PageRow $row
     */
    private static function item(object $row): ImageQualityReportRowDTO
    {
        return new ImageQualityReportRowDTO(
            productId: IntId::from($row->product_id),
            title: $row->title,
            thumbnailUrl: $row->thumbnail_url,
            worstMaster: $row->quality_tier === null ? null : new ProductImageMasterResult(
                ProductImageQualityTier::from($row->quality_tier),
                $row->width,
                $row->height,
                ProductImageMasterSource::from($row->source),
            ),
            imagesNeedingWork: $row->images_needing_work,
        );
    }
}
