<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\Enums\ProductImageQualityTier;
use App\Application\Catalog\Enums\ProductImageStatus;
use App\Application\Catalog\Results\ProductImageMasterResult;
use App\Application\Catalog\Results\ProductImageResult;
use App\Application\Contracts\Catalog\ProductImageQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Models\ProductViewModel;
use App\Infrastructure\Database\DatabaseGateway;
use Override;

/**
 * @phpstan-type ImageRow object{id: string, shopwired_image_id: int|null, position: int|null, shopwired_url: string|null, alt_text: string|null, quality_tier: string|null, width: int|null, height: int|null, source: string|null, upload_failure_reason: string|null, removal_failure_reason: string|null, is_waiting: bool}
 */
final readonly class ProductImageQueryRepository implements ProductImageQueryRepositoryInterface
{
    private const string IMAGES_SQL = <<<'SQL'
        SELECT i.id, i.shopwired_image_id, i.position, i.shopwired_url, i.upload_failure_reason, i.removal_failure_reason, i.created_at, i.last_associated_at,
            coalesce(new_alt_text.alt_text, i.alt_text) AS alt_text,
            m.quality_tier, m.width, m.height, m.source,
            coalesce(m.source = :uploaded AND m.version IS DISTINCT FROM i.live_master_version, false) AS is_waiting
        FROM catalog.product_images i
        LEFT JOIN LATERAL (
            SELECT version, quality_tier, width, height, source
            FROM catalog.product_image_masters
            WHERE product_image_id = i.id
            ORDER BY version DESC
            LIMIT 1
        ) m ON true
        LEFT JOIN LATERAL (
            SELECT alt_text
            FROM catalog.product_image_masters
            WHERE product_image_id = i.id AND version > coalesce(i.live_master_version, 0) AND alt_text IS NOT NULL
            ORDER BY version DESC
            LIMIT 1
        ) new_alt_text ON true
        WHERE i.product_external_id = :product_id AND i.removed_at IS NULL
        SQL;

    /** The product's row comes back without an image when it has none. An image newer than the product's last sync, which refreshed each image it listed, is not in its list yet. */
    private const string PRODUCT_SQL = 'WITH image AS (' . self::IMAGES_SQL . <<<'SQL'
        )
        SELECT image.*
        FROM catalog.products_view p
        LEFT JOIN image ON image.is_waiting
            OR p.images @> jsonb_build_array(jsonb_build_object('id', image.shopwired_image_id))
            OR image.last_associated_at >= (
                SELECT coalesce(max(listed.last_associated_at), CASE p.images WHEN '[]' THEN p.updated_at ELSE '-infinity' END)
                FROM image listed
                WHERE p.images @> jsonb_build_array(jsonb_build_object('id', listed.shopwired_image_id))
            )
            OR EXISTS (SELECT 1 FROM catalog.product_image_uploads u WHERE u.product_image_id = image.id)
        WHERE p.external_id = :product_id
        ORDER BY image.position NULLS LAST, image.created_at, image.id
        SQL;

    private const string IMAGE_SQL = self::IMAGES_SQL . ' AND i.id = :image_id';

    public function __construct(
        private DatabaseGateway $dbGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function requireProduct(IntId $productId): void
    {
        $exists = $this->dbGateway->query(static fn(): bool => ProductViewModel::query()->where('external_id', $productId->value)->exists());
        if (! $exists) {
            throw new RecordNotFoundException('Product', $productId->value);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function imagesOf(IntId $productId): array
    {
        $rows = $this->select(self::PRODUCT_SQL, ['product_id' => $productId->value]);
        if ($rows === []) {
            throw new RecordNotFoundException('Product', $productId->value);
        }

        $images = [];
        foreach ($rows as $row) {
            if (self::isImage($row)) {
                $images[] = self::toResult($row);
            }
        }

        return $images;
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function image(Uuid $imageId, IntId $productId): ProductImageResult
    {
        $row = $this->select(self::IMAGE_SQL, ['product_id' => $productId->value, 'image_id' => $imageId->value])[0] ?? null;
        if ($row === null || ! self::isImage($row)) {
            throw new RecordNotFoundException('Product image', $imageId->value);
        }

        return self::toResult($row);
    }

    /**
     * @param array<string, int|string> $bindings
     *
     * @return list<ImageRow|object{id: null}>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function select(string $sql, array $bindings): array
    {
        /** @var list<ImageRow|object{id: null}> */
        return $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select(
            $sql,
            ['uploaded' => ProductImageMasterSource::Uploaded->value, ...$bindings],
        ));
    }

    /**
     * @param ImageRow|object{id: null} $row
     *
     * @phpstan-assert-if-true ImageRow $row
     */
    private static function isImage(object $row): bool
    {
        return $row->id !== null;
    }

    /**
     * @param ImageRow $row
     */
    private static function toResult(object $row): ProductImageResult
    {
        return new ProductImageResult(
            imageId: new Uuid($row->id),
            shopwiredImageId: $row->shopwired_image_id,
            position: $row->position,
            url: $row->shopwired_url,
            altText: $row->alt_text,
            master: self::master($row),
            status: match (true) {
                $row->upload_failure_reason !== null => ProductImageStatus::Failed,
                $row->is_waiting => ProductImageStatus::Processing,
                $row->removal_failure_reason !== null => ProductImageStatus::Failed,
                default => ProductImageStatus::Live,
            },
            failureReason: $row->upload_failure_reason ?? ($row->is_waiting ? null : $row->removal_failure_reason),
        );
    }

    /**
     * @param ImageRow $row
     */
    private static function master(object $row): ?ProductImageMasterResult
    {
        $tier = ProductImageQualityTier::tryFrom($row->quality_tier ?? '');
        $source = ProductImageMasterSource::tryFrom($row->source ?? '');
        if ($tier === null || $source === null || $row->width === null || $row->height === null) {
            return null;
        }

        return new ProductImageMasterResult($tier, $row->width, $row->height, $source);
    }
}
