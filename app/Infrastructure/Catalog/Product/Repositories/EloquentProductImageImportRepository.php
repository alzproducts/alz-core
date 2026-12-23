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
                ->whereNotIn('id', ProductImageMasterModel::query()->select('product_image_id'))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id', 'upload_failure_reason'])
                ->map(static fn(ProductImageModel $image): ProductImageWithoutMasterDTO => new ProductImageWithoutMasterDTO(
                    imageId: new Uuid($image->id),
                    failureReason: $image->upload_failure_reason,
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
        $image = $this->eloquentGateway->query(
            static fn(): ?ProductImageModel => ProductImageModel::query()->find($imageId->value),
        );

        if ($image === null) {
            throw new RecordNotFoundException('Product image', $imageId->value);
        }

        return $this->hasMaster($imageId) ? null : ProductImageModelMapper::toImport($image);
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
                $image->update(['upload_failure_reason' => $reason]);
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
