<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Catalog\DTOs\ProductImageToImportDTO;
use App\Application\Catalog\DTOs\ProductImageWithoutMasterDTO;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Contracts\Catalog\ProductImageImportRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Mappers\ProductImageModelMapper;
use App\Infrastructure\Catalog\Product\Models\ProductImageMasterModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final readonly class EloquentProductImageImportRepository implements ProductImageImportRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function withoutMaster(): array
    {
        return $this->eloquentGateway->query(static fn(): array => \array_values(
            ProductImageModel::query()
                ->whereNotNull('shopwired_image_id')
                ->whereNotNull('shopwired_url')
                ->whereNull('removed_at')
                ->whereExists(static fn(Builder $product): Builder => $product
                    ->from('catalog.products_view', 'p')
                    ->whereColumn('p.external_id', 'catalog.product_images.product_external_id')
                    ->whereRaw("p.images @> jsonb_build_array(jsonb_build_object('id', shopwired_image_id))"))
                ->whereNotIn('id', ProductImageMasterModel::query()->select('product_image_id'))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id', 'import_failed_at'])
                ->map(static fn(ProductImageModel $image): ProductImageWithoutMasterDTO => new ProductImageWithoutMasterDTO(
                    imageId: new Uuid($image->id),
                    importFailedAt: $image->import_failed_at,
                ))
                ->all(),
        ));
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function importedCount(): int
    {
        return $this->eloquentGateway->query(
            static fn(): int => ProductImageMasterModel::query()->where('source', ProductImageMasterSource::Imported)->count(),
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function toImport(Uuid $imageId): ?ProductImageToImportDTO
    {
        $image = $this->eloquentGateway->findOrFail(ProductImageModel::class, 'id', $imageId->value, entityTypeName: 'Product image');

        return $image->removed_at !== null || $this->hasMaster($imageId) ? null : ProductImageModelMapper::toImport($image);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFailure(Uuid $imageId, string $reason): void
    {
        $this->eloquentGateway->transact(function () use ($imageId, $reason): void {
            // intentional: locked before the check, so a master saved meanwhile is seen and not marked as failed.
            $image = ProductImageModel::query()->lockForUpdate()->find($imageId->value);

            if ($image !== null && ! $this->hasMaster($imageId)) {
                $image->update(['upload_failure_reason' => $reason, 'import_failed_at' => CarbonImmutable::now()]);
            }
        });
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function hasMaster(Uuid $imageId): bool
    {
        return $this->eloquentGateway->exists(ProductImageMasterModel::class, 'product_image_id', $imageId->value);
    }
}
