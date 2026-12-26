<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\DTOs\StaleProductImageDTO;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\Enums\ProductImageStep;
use App\Application\Contracts\Catalog\StaleProductImageQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Database\DatabaseGateway;
use DateTimeImmutable;
use DateTimeInterface;
use Override;

final readonly class StaleProductImageQueryRepository implements StaleProductImageQueryRepositoryInterface
{
    private const string SQL = <<<'SQL'
        WITH current_masters AS (
            SELECT DISTINCT ON (product_image_id) product_image_id, version, source, created_at
            FROM catalog.product_image_masters
            ORDER BY product_image_id, version DESC
        )
        SELECT i.id, i.product_external_id,
            (i.shop_copy_master_version IS DISTINCT FROM m.version OR i.shop_copy_settings_version < :settings_version) AS needs_shop_copy
        FROM catalog.product_images i
        JOIN current_masters m ON m.product_image_id = i.id AND m.source = :uploaded
        JOIN catalog.products_view p ON p.external_id = i.product_external_id
        WHERE i.upload_failure_reason IS NULL
            AND i.removed_at IS NULL
            AND (
                i.shop_copy_settings_version < :settings_version
                OR (i.shop_copy_master_version IS DISTINCT FROM m.version AND m.created_at <= :unfinished_since)
                OR ((i.live_master_version, i.live_settings_version) IS DISTINCT FROM (i.shop_copy_master_version, i.shop_copy_settings_version)
                    AND i.shop_copy_made_at <= :unfinished_since)
            )
            AND (
                i.live_master_version IS DISTINCT FROM m.version
                OR p.images @> jsonb_build_array(jsonb_build_object('id', i.shopwired_image_id))
                OR EXISTS (SELECT 1 FROM catalog.product_image_uploads u WHERE u.product_image_id = i.id)
            )
        ORDER BY m.created_at, i.id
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
    public function staleImages(int $settingsVersion, DateTimeImmutable $unfinishedSince): array
    {
        /** @var list<object{id: string, product_external_id: int, needs_shop_copy: bool}> $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway->connection()->select(self::SQL, [
            'settings_version' => $settingsVersion,
            'uploaded' => ProductImageMasterSource::Uploaded->value,
            'unfinished_since' => $unfinishedSince->format(DateTimeInterface::RFC3339_EXTENDED),
        ]));

        return \array_map(
            static fn(object $row): StaleProductImageDTO => new StaleProductImageDTO(
                imageId: new Uuid($row->id),
                productId: IntId::from($row->product_external_id),
                missingStep: $row->needs_shop_copy ? ProductImageStep::MakeShopCopy : ProductImageStep::UploadToShopwired,
            ),
            $rows,
        );
    }
}
