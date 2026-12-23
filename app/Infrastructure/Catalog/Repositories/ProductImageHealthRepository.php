<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\DTOs\LiveProductImageDTO;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Contracts\Catalog\ProductImageHealthRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Database\DatabaseGateway;
use Override;

final readonly class ProductImageHealthRepository implements ProductImageHealthRepositoryInterface
{
    private const string LIVE_IMAGES = <<<'SQL'
        FROM catalog.product_images i
        JOIN catalog.products_view p ON p.external_id = i.product_external_id
            AND p.images @> jsonb_build_array(jsonb_build_object('id', i.shopwired_image_id))
        WHERE i.removed_at IS NULL AND i.shopwired_url IS NOT NULL
        SQL;

    private const string IDS_SQL = 'SELECT i.id ' . self::LIVE_IMAGES . ' ORDER BY i.created_at, i.id';

    /**
     * ShopWired's file comes from the upload that is being finished, from the shop copy that went live, or, for an
     * image that alz-core never uploaded, from ShopWired itself: its imported master is that same file.
     */
    private const string IMAGE_SQL = <<<'SQL'
        WITH live AS (
            SELECT i.*
        SQL . ' ' . self::LIVE_IMAGES . <<<'SQL'
             AND i.id = :image_id
        )
        SELECT l.product_external_id, l.shopwired_image_id, l.shopwired_url, l.position, source.width, source.height,
            CASE WHEN l.checked_shopwired_image_id = l.shopwired_image_id THEN l.checked_file_size END AS last_file_size
        FROM live l
        LEFT JOIN LATERAL (
            SELECT u.width, u.height
            FROM catalog.product_image_uploads u
            WHERE u.product_image_id = l.id AND u.shopwired_image_id = l.shopwired_image_id
            UNION ALL
            SELECT l.shop_copy_width, l.shop_copy_height
            WHERE (l.live_master_version, l.live_settings_version) = (l.shop_copy_master_version, l.shop_copy_settings_version)
            UNION ALL
            SELECT m.width, m.height
            FROM catalog.product_image_masters m
            WHERE m.product_image_id = l.id AND m.source = :imported AND l.live_master_version IS NULL
                AND NOT EXISTS (SELECT 1 FROM catalog.product_image_uploads u WHERE u.product_image_id = l.id AND u.shopwired_image_id IS NOT NULL)
        ) source ON true
        SQL;

    private const string RECORD_SQL = <<<'SQL'
        UPDATE catalog.product_images
        SET checked_shopwired_image_id = shopwired_image_id, checked_file_size = ?
        WHERE id = ? AND shopwired_image_id = ?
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
    public function liveImageIds(): array
    {
        /** @var list<object{id: string}> $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select(self::IDS_SQL));

        return \array_map(static fn(object $row): Uuid => new Uuid($row->id), $rows);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function liveImage(Uuid $imageId): ?LiveProductImageDTO
    {
        /** @var list<object{product_external_id: int, shopwired_image_id: int, shopwired_url: string, position: int|null, width: int|null, height: int|null, last_file_size: int|null}> $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select(self::IMAGE_SQL, [
            'image_id' => $imageId->value,
            'imported' => ProductImageMasterSource::Imported->value,
        ]));
        $row = $rows[0] ?? null;

        return $row === null ? null : new LiveProductImageDTO(
            productId: IntId::from($row->product_external_id),
            image: new ProductImage(id: $row->shopwired_image_id, url: $row->shopwired_url, description: null, sortOrder: (int) $row->position),
            recordedSize: $row->width === null || $row->height === null ? null : [$row->width, $row->height],
            lastFileSize: $row->last_file_size,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function recordFileSize(Uuid $imageId, int $shopwiredImageId, int $fileSize): void
    {
        $this->dbGateway->runSql(self::RECORD_SQL, [$fileSize, $imageId->value, $shopwiredImageId]);
    }
}
