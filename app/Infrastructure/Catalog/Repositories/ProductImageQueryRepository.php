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
    /** The product's row comes back without an image when it has none. */
    private const string PRODUCT_SQL = <<<'SQL'
        SELECT i.*
        FROM catalog.products_view p
        LEFT JOIN catalog.product_images_view i ON i.product_external_id = p.external_id AND i.is_on_product
        WHERE p.external_id = :product_id
        ORDER BY i.position NULLS LAST, i.created_at, i.id
        SQL;

    private const string IMAGE_SQL = 'SELECT * FROM catalog.product_images_view WHERE product_external_id = :product_id AND id = :image_id';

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
        return $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select($sql, $bindings));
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
